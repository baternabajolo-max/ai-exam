<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AcademicTermController extends Controller
{
    public function index(): View
    {
        $academicTermMigrationPending = Schema::hasColumn('academic_terms', 'semester');
        $departments = Department::query()
            ->with(['courses' => fn ($query) => $query->with('majors')->orderBy('name')])
            ->orderBy('name')
            ->get();
        $terms = AcademicTerm::query()
            ->with([
                'department:id,name',
                'courses' => fn ($query) => $query->with('majors'),
                'activeCourses:id,name,department_id',
            ])
            ->withCount('enrollments')
            ->orderByDesc('created_at')
            ->get();
        $latestArchivedTermIdsByDepartment = AcademicTerm::query()
            ->where('status', AcademicTerm::STATUS_ARCHIVED)
            ->orderByDesc('archived_at')
            ->orderByDesc('id')
            ->get(['id', 'department_id'])
            ->groupBy('department_id')
            ->map(fn ($departmentTerms): int => (int) $departmentTerms->first()->id);
        $activeDepartmentIds = $terms
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->pluck('department_id')
            ->map(static fn (int|string $departmentId): int => (int) $departmentId)
            ->all();
        $activeTerms = $terms
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->values();
        $normalizedActiveAcademicYears = $activeTerms
            ->map(fn (AcademicTerm $term): ?string => $this->normalizeAcademicYear($term->academic_year))
            ->unique()
            ->values();
        $hasConflictingActiveAcademicYears = $activeTerms->contains(
            fn (AcademicTerm $term): bool => $this->normalizeAcademicYear($term->academic_year) === null,
        ) || $normalizedActiveAcademicYears->count() > 1;
        $activeAcademicYear = ! $hasConflictingActiveAcademicYears && $normalizedActiveAcademicYears->count() === 1
            ? $normalizedActiveAcademicYears->first()
            : null;
        $invalidAcademicTermsByDepartment = $terms
            ->filter(fn (AcademicTerm $term): bool => $this->normalizeAcademicYear($term->academic_year) === null)
            ->groupBy('department_id')
            ->map(fn ($departmentTerms): array => $departmentTerms
                ->map(fn (AcademicTerm $term): array => ['academic_year' => $term->academic_year])
                ->all());
        $blockedActivationYearsByTerm = $terms
            ->filter(fn (AcademicTerm $term): bool => $term->status === AcademicTerm::STATUS_DRAFT
                && ($this->normalizeAcademicYear($term->academic_year) === null
                    || ($activeTerms->isNotEmpty()
                        && ($hasConflictingActiveAcademicYears
                            || $this->normalizeAcademicYear($term->academic_year) !== $activeAcademicYear))))
            ->mapWithKeys(fn (AcademicTerm $term): array => [
                $term->id => $this->normalizeAcademicYear($term->academic_year) === null
                    ? null
                    : ($hasConflictingActiveAcademicYears ? 'conflicting active years' : $activeAcademicYear),
            ]);
        $availableAcademicYearsByDepartment = $departments->mapWithKeys(fn (Department $department): array => [
            $department->id => $this->availableAcademicYears((int) $department->id),
        ]);
        $configuredAcademicYearsByDepartment = $terms
            ->filter(fn (AcademicTerm $term): bool => $this->normalizeAcademicYear($term->academic_year) !== null)
            ->groupBy('department_id')
            ->map(fn ($departmentTerms): array => $departmentTerms
                ->map(fn (AcademicTerm $term): string => $this->normalizeAcademicYear($term->academic_year))
                ->all());
        $reopenableAcademicTermIds = $academicTermMigrationPending
            ? []
            : $terms
                ->filter(fn (AcademicTerm $term): bool => $term->status === AcademicTerm::STATUS_ARCHIVED
                    && $term->archived_at !== null
                    && $this->normalizeAcademicYear($term->academic_year) !== null
                    && $term->activeCourses->isNotEmpty()
                    && $latestArchivedTermIdsByDepartment->get($term->department_id) === (int) $term->id
                    && ! in_array((int) $term->department_id, $activeDepartmentIds, true)
                    && ($activeTerms->isEmpty()
                        || (! $hasConflictingActiveAcademicYears
                            && $this->normalizeAcademicYear($term->academic_year) === $activeAcademicYear)))
                ->map(static fn (AcademicTerm $term): int => (int) $term->id)
                ->values()
                ->all();

        return view('super-admin.academic-terms.index', compact(
            'departments',
            'terms',
            'availableAcademicYearsByDepartment',
            'configuredAcademicYearsByDepartment',
            'invalidAcademicTermsByDepartment',
            'blockedActivationYearsByTerm',
            'academicTermMigrationPending',
            'reopenableAcademicTermIds',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        if (Schema::hasColumn('academic_terms', 'semester')) {
            return back()
                ->withErrors([
                    'academic_year' => 'Term creation is paused until the pending academic-term migration is completed.',
                ])
                ->withInput();
        }

        $departmentId = filter_var($request->input('department_id'), FILTER_VALIDATE_INT);
        if ($departmentId === false || $departmentId === null
            || ! Department::query()->whereKey($departmentId)->exists()) {
            return back()
                ->withErrors([
                    'department_id' => 'Select an existing college before creating an academic term.',
                ])
                ->withInput();
        }

        $availableAcademicYears = $departmentId === false || $departmentId === null
            ? []
            : $this->availableAcademicYears((int) $departmentId);

        if ($availableAcademicYears === null) {
            return back()
                ->withErrors([
                    'academic_year' => 'Review the existing invalid academic-year record for this college before creating another term.',
                ])
                ->withInput();
        }

        $validated = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'academic_year' => [
                'required',
                'regex:/^\d{4}-\d{4}$/',
                Rule::in($availableAcademicYears),
                Rule::unique('academic_terms', 'academic_year')->where(fn ($query) => $query
                    ->where('department_id', $departmentId)),
            ],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'course_ids' => ['required', 'array', 'min:1'],
            'course_ids.*' => ['required', 'integer', 'distinct', 'exists:courses,id'],
            'major_ids' => ['sometimes', 'array'],
            'major_ids.*' => ['array'],
            'major_ids.*.*' => ['required', 'integer', 'distinct', 'exists:majors,id'],
        ]);

        $courseIds = collect($validated['course_ids'])->map(static fn (int|string $id): int => (int) $id);
        $selectedCourses = Department::query()
            ->findOrFail($validated['department_id'])
            ->courses()
            ->whereIn('courses.id', $courseIds)
            ->with('majors:id,course_id,name')
            ->get()
            ->keyBy('id');
        if ($selectedCourses->count() !== $courseIds->count()) {
            return back()
                ->withErrors(['course_ids' => 'Choose programs belonging to the selected college.'])
                ->withInput();
        }

        $selectedMajorIdsByCourse = collect($validated['major_ids'] ?? [])
            ->map(fn (array $majorIds): array => collect($majorIds)
                ->map(static fn (int|string $majorId): int => (int) $majorId)
                ->values()
                ->all());
        $selectedCourseKeys = $courseIds->map(static fn (int $courseId): string => (string) $courseId)->all();
        if ($selectedMajorIdsByCourse->keys()->diff($selectedCourseKeys)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'major_ids' => 'Choose majors only for programs included in this term.',
            ]);
        }

        foreach ($selectedCourses as $course) {
            $majorIds = $selectedMajorIdsByCourse->get((string) $course->id, []);
            $courseMajorIds = $course->majors->modelKeys();
            if ($courseMajorIds !== [] && $majorIds === []) {
                throw ValidationException::withMessages([
                    'major_ids.'.$course->id => 'Choose at least one major for '.$course->name.'.',
                ]);
            }

            if (array_diff($majorIds, $courseMajorIds) !== []) {
                throw ValidationException::withMessages([
                    'major_ids.'.$course->id => 'Choose majors belonging to '.$course->name.'.',
                ]);
            }
        }

        DB::transaction(function () use ($validated, $courseIds, $selectedCourses, $selectedMajorIdsByCourse): void {
            $term = AcademicTerm::create([
                'department_id' => $validated['department_id'],
                'academic_year' => $validated['academic_year'],
                'starts_on' => $validated['starts_on'] ?? null,
                'ends_on' => $validated['ends_on'] ?? null,
                'status' => AcademicTerm::STATUS_DRAFT,
            ]);
            $term->courses()->sync($courseIds->mapWithKeys(
                fn (int $courseId): array => [$courseId => [
                    'majors_restricted' => $selectedCourses->get($courseId)->majors->isNotEmpty(),
                ]],
            )->all());

            $majorOfferings = $selectedMajorIdsByCourse
                ->flatMap(fn (array $majorIds, int|string $courseId): array => array_map(
                    fn (int $majorId): array => [
                        'academic_term_id' => $term->id,
                        'course_id' => (int) $courseId,
                        'major_id' => $majorId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    $majorIds,
                ))
                ->all();
            if ($majorOfferings !== []) {
                DB::table('academic_term_course_majors')->insert($majorOfferings);
            }
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term created as a draft. Activate it when its programs are ready.');
    }

    public function activate(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        DB::transaction(function () use ($request, $academicTerm): void {
            Department::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status !== AcademicTerm::STATUS_ARCHIVED, 404);
            $termAcademicYear = $this->normalizeAcademicYear($term->academic_year);

            if ($termAcademicYear === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This term has an invalid academic year and cannot be activated.',
                ]);
            }

            $activeTerms = AcademicTerm::query()
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->where('id', '!=', $term->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($activeTerms->contains(
                fn (AcademicTerm $activeTerm): bool => $this->normalizeAcademicYear($activeTerm->academic_year)
                    !== $termAcademicYear,
            )) {
                throw ValidationException::withMessages([
                    'academic_term' => 'End the active academic year before activating a term for a different year. This term remains a draft.',
                ]);
            }

            abort_if(
                $term->activeCourses()->doesntExist(),
                422,
                'Keep at least one program active before activating this term.',
            );

            $archivedAt = now();
            $activeTerms
                ->where('department_id', $term->department_id)
                ->each(function (AcademicTerm $previousTerm) use ($request, $archivedAt): void {
                    $this->archiveTerm($previousTerm, $request->user(), $archivedAt);
                });

            $term->update([
                'status' => AcademicTerm::STATUS_ACTIVE,
                'activated_at' => $term->activated_at ?? $archivedAt,
                'activated_by' => $request->user()->id,
            ]);

            $this->enrollApprovedStudents($term, $archivedAt);
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term activated. Its programs are now available for student registration.');
    }

    public function endProgram(Request $request, AcademicTerm $academicTerm, Course $course): RedirectResponse
    {
        DB::transaction(function () use ($request, $academicTerm, $course): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status === AcademicTerm::STATUS_ACTIVE, 404);

            $offering = DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            abort_if($offering === null || $offering->ended_at !== null, 404);

            $endedAt = now();
            DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => $endedAt,
                    'ended_by' => $request->user()->id,
                    'updated_at' => $endedAt,
                ]);

            $activeEnrollments = $term->enrollments()
                ->where('course_id', $course->id)
                ->where('status', StudentEnrollment::STATUS_ACTIVE)
                ->get(['id', 'user_id']);
            $enrollmentIds = $activeEnrollments->modelKeys();

            StudentEnrollment::query()
                ->whereKey($enrollmentIds)
                ->update([
                    'status' => StudentEnrollment::STATUS_COMPLETED,
                    'ended_at' => $endedAt,
                    'updated_at' => $endedAt,
                ]);

            if (config('session.driver') === 'database' && $activeEnrollments->isNotEmpty()) {
                DB::connection(config('session.connection'))
                    ->table(config('session.table'))
                    ->whereIn('user_id', $activeEnrollments->pluck('user_id')->unique())
                    ->delete();
            }

            $term->modules()
                ->where('course_id', $course->id)
                ->whereNull('archived_at')
                ->update([
                    'archived_at' => $endedAt,
                    'archived_by' => $request->user()->id,
                ]);

            StudySession::query()
                ->where('academic_term_id', $term->id)
                ->whereHas('module', fn (Builder $query) => $query->where('course_id', $course->id))
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => $endedAt,
                    'pause_reason' => 'program_ended',
                    'updated_at' => $endedAt,
                ]);
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Program ended for this academic term. Its student and learning history has been preserved.');
    }

    public function archive(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        DB::transaction(function () use ($request, $academicTerm): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            if ($term->status !== AcademicTerm::STATUS_ARCHIVED) {
                $this->archiveTerm($term, $request->user(), now());
            }
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term ended. New registrations and study credit for it are closed.');
    }

    public function destroy(AcademicTerm $academicTerm): RedirectResponse
    {
        DB::transaction(function () use ($academicTerm): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            if ($term->status === AcademicTerm::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Archive this active term before deleting it.',
                ]);
            }

            if ($this->hasTermActivity($term)) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This term cannot be deleted because learning or assessment activity is attached.',
                ]);
            }

            $term->enrollments()->delete();
            $term->courses()->detach();
            $term->delete();
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term deleted. Its enrollments and program offerings were removed.');
    }

    public function reopen(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $reopenedAt = now();

        DB::transaction(function () use ($request, $academicTerm, $reopenedAt): void {
            Department::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            if (Schema::hasColumn('academic_terms', 'semester')) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Term reopening is paused until the pending academic-term migration is completed.',
                ]);
            }

            if ($term->status !== AcademicTerm::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Only archived terms can be reopened.',
                ]);
            }

            if ($this->normalizeAcademicYear($term->academic_year) === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This term has an invalid academic-year value and cannot be reopened.',
                ]);
            }

            if ($term->archived_at === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This term has no archive record and cannot be reopened.',
                ]);
            }

            $termAcademicYear = $this->normalizeAcademicYear($term->academic_year);
            $activeTerms = AcademicTerm::query()
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($activeTerms->contains('department_id', $term->department_id)) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Archive the active term for this college before reopening another term.',
                ]);
            }

            if ($activeTerms->contains(
                fn (AcademicTerm $activeTerm): bool => $this->normalizeAcademicYear($activeTerm->academic_year)
                    !== $termAcademicYear,
            )) {
                throw ValidationException::withMessages([
                    'academic_term' => 'End the active academic year before reopening a term for a different year.',
                ]);
            }

            $latestArchivedTermId = AcademicTerm::query()
                ->where('department_id', $term->department_id)
                ->where('status', AcademicTerm::STATUS_ARCHIVED)
                ->orderByDesc('archived_at')
                ->orderByDesc('id')
                ->value('id');

            if ((int) $latestArchivedTermId !== (int) $term->id) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Only the most recently archived term for this college can be reopened.',
                ]);
            }

            if ($term->activeCourses()->doesntExist()) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Keep at least one program active before reopening this term.',
                ]);
            }

            $term->modules()
                ->where('archived_at', $term->archived_at)
                ->where('archived_by', $term->archived_by)
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                ]);

            $term->topics()
                ->where('archive_source', 'academic_term')
                ->where('archived_at', $term->archived_at)
                ->where('archived_by', $term->archived_by)
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                    'archive_source' => null,
                ]);

            $term->update([
                'status' => AcademicTerm::STATUS_ACTIVE,
                'activated_at' => $reopenedAt,
                'activated_by' => $request->user()->id,
                'archived_at' => null,
                'archived_by' => null,
            ]);

            $activeOfferings = $term->activeCourses()->get();
            $unrestrictedCourseIds = $activeOfferings
                ->filter(fn (Course $course): bool => ! $course->pivot->majors_restricted)
                ->modelKeys();
            $restrictedMajorIdsByCourse = DB::table('academic_term_course_majors')
                ->where('academic_term_id', $term->id)
                ->get(['course_id', 'major_id'])
                ->groupBy('course_id')
                ->map(fn ($majorOfferings) => $majorOfferings->pluck('major_id')->map(
                    static fn (int|string $majorId): int => (int) $majorId,
                ));
            $term->enrollments()
                ->whereIn('course_id', $term->activeCourses()->select('courses.id'))
                ->where('status', StudentEnrollment::STATUS_COMPLETED)
                ->where(function (Builder $query) use ($unrestrictedCourseIds, $restrictedMajorIdsByCourse): void {
                    $query->whereIn('course_id', $unrestrictedCourseIds);
                    foreach ($restrictedMajorIdsByCourse as $courseId => $majorIds) {
                        $query->orWhere(function (Builder $courseQuery) use ($courseId, $majorIds): void {
                            $courseQuery->where('course_id', $courseId)
                                ->whereIn('major_id', $majorIds);
                        });
                    }
                })
                ->whereHas('student', fn (Builder $query) => $query
                    ->where('role', 'student')
                    ->where('status', 'approved'))
                ->update([
                    'status' => StudentEnrollment::STATUS_ACTIVE,
                    'ended_at' => null,
                    'updated_at' => $reopenedAt,
                ]);

            $this->enrollApprovedStudents($term, $reopenedAt);
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term reopened. Previously ended study sessions remain closed.');
    }

    private function archiveTerm(AcademicTerm $term, User $actor, Carbon $archivedAt): void
    {
        $activeStudentIds = $term->enrollments()
            ->where('status', StudentEnrollment::STATUS_ACTIVE)
            ->pluck('user_id');

        $term->update([
            'status' => AcademicTerm::STATUS_ARCHIVED,
            'archived_at' => $archivedAt,
            'archived_by' => $actor->id,
        ]);

        $term->modules()
            ->whereNull('archived_at')
            ->update([
                'archived_at' => $archivedAt,
                'archived_by' => $actor->id,
            ]);

        $term->topics()
            ->where('is_folder', true)
            ->whereNull('archived_at')
            ->update([
                'archived_at' => $archivedAt,
                'archived_by' => $actor->id,
                'archive_source' => 'academic_term',
            ]);

        $term->enrollments()
            ->where('status', StudentEnrollment::STATUS_ACTIVE)
            ->update([
                'status' => StudentEnrollment::STATUS_COMPLETED,
                'ended_at' => $archivedAt,
                'updated_at' => $archivedAt,
            ]);

        if (config('session.driver') === 'database' && $activeStudentIds->isNotEmpty()) {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->whereIn('user_id', $activeStudentIds)
                ->delete();
        }

        StudySession::query()
            ->where('academic_term_id', $term->id)
            ->whereNull('ended_at')
            ->update([
                'ended_at' => $archivedAt,
                'pause_reason' => 'term_archived',
                'updated_at' => $archivedAt,
            ]);
    }

    private function enrollApprovedStudents(AcademicTerm $term, Carbon $enrolledAt): void
    {
        $offeredCourses = $term->activeCourses()->get();
        $offeredMajorIdsByCourse = DB::table('academic_term_course_majors')
            ->where('academic_term_id', $term->id)
            ->get(['course_id', 'major_id'])
            ->groupBy('course_id')
            ->map(fn ($majorOfferings) => $majorOfferings->pluck('major_id')->map(
                static fn (int|string $majorId): int => (int) $majorId,
            ));
        $students = User::query()
            ->where('role', 'student')
            ->where('status', 'approved')
            ->where('department_id', $term->department_id)
            ->whereIn('course_id', $offeredCourses->modelKeys())
            ->get(['id', 'department_id', 'course_id', 'major_id']);

        StudentEnrollment::query()->insertOrIgnore(
            $students
                ->filter(function (User $student) use ($offeredCourses, $offeredMajorIdsByCourse): bool {
                    $offering = $offeredCourses->firstWhere('id', $student->course_id);

                    return $offering !== null
                        && (! $offering->pivot->majors_restricted
                            || ($student->major_id !== null
                                && $offeredMajorIdsByCourse->get($student->course_id, collect())
                                    ->contains((int) $student->major_id)));
                })
                ->map(fn (User $student): array => [
                    'user_id' => $student->id,
                    'department_id' => $student->department_id,
                    'course_id' => $student->course_id,
                    'major_id' => $student->major_id,
                    'academic_term_id' => $term->id,
                    'status' => StudentEnrollment::STATUS_ACTIVE,
                    'enrolled_at' => $enrolledAt,
                    'created_at' => $enrolledAt,
                    'updated_at' => $enrolledAt,
                ])->all(),
        );
    }

    private function hasTermActivity(AcademicTerm $term): bool
    {
        $enrollmentIds = $term->enrollments()->select('id');

        return $term->modules()->exists()
            || $term->topics()->exists()
            || $term->subtopics()->exists()
            || $term->tests()->exists()
            || Result::query()
                ->where('academic_term_id', $term->id)
                ->orWhereIn('student_enrollment_id', $enrollmentIds)
                ->exists()
            || StudySession::query()
                ->where('academic_term_id', $term->id)
                ->orWhereIn('student_enrollment_id', $enrollmentIds)
                ->exists();
    }

    /**
     * @return array<int, string>|null
     */
    private function availableAcademicYears(int $departmentId): ?array
    {
        $hasInvalidAcademicYear = AcademicTerm::query()
            ->where('department_id', $departmentId)
            ->pluck('academic_year')
            ->contains(fn (string $academicYear): bool => $this->normalizeAcademicYear($academicYear) === null);

        if ($hasInvalidAcademicYear) {
            return null;
        }

        $activeYear = AcademicTerm::query()
            ->where('department_id', $departmentId)
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->orderByDesc('updated_at')
            ->value('academic_year');

        if ($activeYear !== null) {
            $startYear = $this->academicYearStart($activeYear);
        } else {
            $latestArchivedYear = AcademicTerm::query()
                ->where('department_id', $departmentId)
                ->where('status', AcademicTerm::STATUS_ARCHIVED)
                ->orderByDesc('academic_year')
                ->value('academic_year');

            if ($latestArchivedYear !== null) {
                $startYear = $this->academicYearStart($latestArchivedYear) + 1;
            } else {
                $firstDraftYear = AcademicTerm::query()
                    ->where('department_id', $departmentId)
                    ->where('status', AcademicTerm::STATUS_DRAFT)
                    ->orderBy('academic_year')
                    ->value('academic_year');

                $startYear = $firstDraftYear === null
                    ? now()->year
                    : $this->academicYearStart($firstDraftYear);
            }
        }

        return array_map(
            static fn (int $year): string => $year.'-'.($year + 1),
            range($startYear, $startYear + 2),
        );
    }

    private function academicYearStart(string $academicYear): int
    {
        $normalizedAcademicYear = $this->normalizeAcademicYear($academicYear);

        if ($normalizedAcademicYear === null) {
            throw new \RuntimeException('An academic term has an invalid academic-year value.');
        }

        return (int) substr($normalizedAcademicYear, 0, 4);
    }

    private function normalizeAcademicYear(string $academicYear): ?string
    {
        if (! preg_match('/^\s*(\d{4})\s*[-–]\s*(\d{4})\s*$/u', $academicYear, $matches)
            || (int) $matches[2] !== (int) $matches[1] + 1) {
            return null;
        }

        return $matches[1].'-'.$matches[2];
    }
}
