<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $termGroups = [];
        foreach (DB::table('academic_terms')->get(['id', 'department_id', 'academic_year']) as $term) {
            $academicYear = $this->normalizeAcademicYear((string) $term->academic_year, (int) $term->id);
            $termGroups[$term->department_id][$academicYear][] = (int) $term->id;
        }

        Schema::table('academic_terms', function (Blueprint $table): void {
            $table->dropUnique('academic_terms_department_year_semester_unique');
        });

        Schema::table('topics', function (Blueprint $table): void {
            $table->dropUnique('topics_course_term_name_folder_unique');
            $table->dropUnique('topics_course_term_name_key_folder_unique');
        });

        DB::transaction(function () use ($termGroups): void {
            foreach ($termGroups as $departmentId => $academicYears) {
                foreach ($academicYears as $academicYear => $termIds) {
                    DB::table('academic_terms')
                        ->whereIn('id', $termIds)
                        ->update(['academic_year' => $academicYear]);

                    $this->mergeAcademicYearTerms((int) $departmentId, $academicYear, $termIds);
                }
            }

            $this->mergeDuplicateTopics();
        });

        Schema::table('topics', function (Blueprint $table): void {
            $table->unique(
                ['course_id', 'academic_term_id', 'name', 'is_folder'],
                'topics_course_term_name_folder_unique',
            );
            $table->unique(
                ['course_id', 'academic_term_id', 'name_key', 'is_folder'],
                'topics_course_term_name_key_folder_unique',
            );
        });

        Schema::table('academic_terms', function (Blueprint $table): void {
            $table->unique(
                ['department_id', 'academic_year'],
                'academic_terms_department_year_unique',
            );
            $table->dropColumn('semester');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Academic-term consolidation cannot be reversed because semester-specific links have been merged.');
    }

    private function normalizeAcademicYear(string $academicYear, int $termId): string
    {
        if (! preg_match('/^\s*(\d{4})\s*[-–]\s*(\d{4})\s*$/u', $academicYear, $matches)
            || (int) $matches[2] !== (int) $matches[1] + 1) {
            throw new RuntimeException("Academic term {$termId} has an unsupported academic-year value.");
        }

        return $matches[1].'-'.$matches[2];
    }

    /**
     * @param  array<int, int>  $termIds
     */
    private function mergeAcademicYearTerms(int $departmentId, string $academicYear, array $termIds): void
    {
        $terms = DB::table('academic_terms')
            ->where('department_id', $departmentId)
            ->where('academic_year', $academicYear)
            ->whereIn('id', $termIds)
            ->get()
            ->all();

        usort($terms, function (object $left, object $right): int {
            $statusOrder = $this->termStatusPriority($right->status) <=> $this->termStatusPriority($left->status);

            if ($statusOrder !== 0) {
                return $statusOrder;
            }

            $updatedOrder = strcmp((string) $right->updated_at, (string) $left->updated_at);

            return $updatedOrder !== 0 ? $updatedOrder : ((int) $left->id <=> (int) $right->id);
        });

        $canonicalTerm = $terms[0];
        $canonicalTermId = (int) $canonicalTerm->id;
        $allTermIds = array_map(static fn (object $term): int => (int) $term->id, $terms);
        $otherTermIds = array_values(array_diff($allTermIds, [$canonicalTermId]));

        $this->mergeTermOfferings($allTermIds, $canonicalTermId);
        $this->mergeStudentEnrollments($allTermIds, $canonicalTermId);

        foreach (['modules', 'topics', 'subtopics', 'tests', 'study_sessions', 'results'] as $table) {
            DB::table($table)
                ->whereIn('academic_term_id', $allTermIds)
                ->update(['academic_term_id' => $canonicalTermId]);
        }

        $activationTerms = array_values(array_filter($terms, static fn (object $term): bool => $term->activated_at !== null));
        usort($activationTerms, static fn (object $left, object $right): int => strcmp(
            (string) $left->activated_at,
            (string) $right->activated_at,
        ) ?: ((int) $left->id <=> (int) $right->id));
        $archiveTerms = array_values(array_filter($terms, static fn (object $term): bool => $term->archived_at !== null));
        usort($archiveTerms, static fn (object $left, object $right): int => strcmp(
            (string) $right->archived_at,
            (string) $left->archived_at,
        ) ?: ((int) $right->id <=> (int) $left->id));
        $startsOn = $this->firstSortedValue($terms, 'starts_on');
        $endsOn = $this->lastSortedValue($terms, 'ends_on');
        $createdAt = $this->firstSortedValue($terms, 'created_at');
        $updatedAt = $this->lastSortedValue($terms, 'updated_at');
        $isArchived = $canonicalTerm->status === 'archived';

        DB::table('academic_terms')
            ->where('id', $canonicalTermId)
            ->update([
                'department_id' => $departmentId,
                'academic_year' => $academicYear,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => $canonicalTerm->status,
                'activated_at' => $activationTerms[0]->activated_at ?? null,
                'activated_by' => $activationTerms[0]->activated_by ?? null,
                'archived_at' => $isArchived ? ($archiveTerms[0]->archived_at ?? null) : null,
                'archived_by' => $isArchived ? ($archiveTerms[0]->archived_by ?? null) : null,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

        if ($otherTermIds !== []) {
            DB::table('academic_term_courses')
                ->whereIn('academic_term_id', $otherTermIds)
                ->delete();
            DB::table('academic_terms')
                ->whereIn('id', $otherTermIds)
                ->delete();
        }
    }

    /**
     * @param  array<int, int>  $termIds
     */
    private function mergeTermOfferings(array $termIds, int $canonicalTermId): void
    {
        $offerings = DB::table('academic_term_courses')
            ->whereIn('academic_term_id', $termIds)
            ->orderBy('id')
            ->get(['course_id', 'created_at', 'updated_at'])
            ->unique('course_id')
            ->map(static fn (object $offering): array => [
                'academic_term_id' => $canonicalTermId,
                'course_id' => $offering->course_id,
                'created_at' => $offering->created_at,
                'updated_at' => $offering->updated_at,
            ])
            ->values()
            ->all();

        if ($offerings !== []) {
            DB::table('academic_term_courses')->insertOrIgnore($offerings);
        }
    }

    /**
     * @param  array<int, int>  $termIds
     */
    private function mergeStudentEnrollments(array $termIds, int $canonicalTermId): void
    {
        DB::table('student_enrollments')
            ->whereIn('academic_term_id', $termIds)
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('user_id')
            ->chunk(200, function ($duplicateUsers) use ($termIds, $canonicalTermId): void {
                foreach ($duplicateUsers as $duplicateUser) {
                    $enrollments = DB::table('student_enrollments')
                        ->whereIn('academic_term_id', $termIds)
                        ->where('user_id', $duplicateUser->user_id)
                        ->orderByDesc('updated_at')
                        ->orderByDesc('id')
                        ->get();
                    $canonicalEnrollment = $enrollments->first();
                    $duplicateEnrollmentIds = $enrollments->skip(1)->pluck('id')->all();

                    if ($duplicateEnrollmentIds !== []) {
                        DB::table('results')
                            ->whereIn('student_enrollment_id', $duplicateEnrollmentIds)
                            ->update(['student_enrollment_id' => $canonicalEnrollment->id]);
                        DB::table('study_sessions')
                            ->whereIn('student_enrollment_id', $duplicateEnrollmentIds)
                            ->update(['student_enrollment_id' => $canonicalEnrollment->id]);
                        DB::table('student_enrollments')
                            ->whereIn('id', $duplicateEnrollmentIds)
                            ->delete();
                    }

                    DB::table('student_enrollments')
                        ->where('id', $canonicalEnrollment->id)
                        ->update([
                            'academic_term_id' => $canonicalTermId,
                            'enrolled_at' => $this->firstSortedValue($enrollments->all(), 'enrolled_at'),
                        ]);
                }
            });

        DB::table('student_enrollments')
            ->whereIn('academic_term_id', $termIds)
            ->update(['academic_term_id' => $canonicalTermId]);
    }

    private function mergeDuplicateTopics(): void
    {
        $duplicateGroups = DB::table('topics')
            ->whereNotNull('academic_term_id')
            ->select('course_id', 'academic_term_id', 'name_key', 'is_folder')
            ->groupBy('course_id', 'academic_term_id', 'name_key', 'is_folder')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            $topicIds = DB::table('topics')
                ->where('course_id', $group->course_id)
                ->where('academic_term_id', $group->academic_term_id)
                ->where('name_key', $group->name_key)
                ->where('is_folder', $group->is_folder)
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->all();
            $canonicalTopicId = array_shift($topicIds);

            if ($topicIds === []) {
                continue;
            }

            DB::table('question_bank_items')
                ->whereIn('topic_id', $topicIds)
                ->update(['topic_id' => $canonicalTopicId]);
            DB::table('questions')
                ->whereIn('topic_id', $topicIds)
                ->update(['topic_id' => $canonicalTopicId]);
            DB::table('topics')->whereIn('id', $topicIds)->delete();
        }
    }

    private function termStatusPriority(string $status): int
    {
        return match ($status) {
            'active' => 3,
            'draft' => 2,
            'archived' => 1,
            default => 0,
        };
    }

    /**
     * @param  array<int, object>  $records
     */
    private function firstSortedValue(array $records, string $column): ?string
    {
        $values = array_values(array_filter(array_map(
            static fn (object $record): ?string => $record->{$column} === null
                ? null
                : (string) $record->{$column},
            $records,
        )));
        sort($values);

        return $values[0] ?? null;
    }

    /**
     * @param  array<int, object>  $records
     */
    private function lastSortedValue(array $records, string $column): ?string
    {
        $values = array_values(array_filter(array_map(
            static fn (object $record): ?string => $record->{$column} === null
                ? null
                : (string) $record->{$column},
            $records,
        )));
        rsort($values);

        return $values[0] ?? null;
    }
};
