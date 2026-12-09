<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Models\Module;
use App\Models\QuestionBankItem;
use App\Models\Result;
use App\Models\Reviewer;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\Test;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DepartmentRecordDeletionService
{
    public function deleteProgram(Course $course): void
    {
        $filePaths = DB::transaction(function () use ($course): array {
            $lockedCourse = Course::query()
                ->whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->deleteRecords([$lockedCourse->id]);
        });

        $this->deleteStoredFiles($filePaths);
    }

    public function deleteCollege(Department $department): void
    {
        $filePaths = DB::transaction(function () use ($department): array {
            $lockedDepartment = Department::query()
                ->whereKey($department->id)
                ->lockForUpdate()
                ->firstOrFail();
            $courseIds = Course::query()
                ->where('department_id', $lockedDepartment->id)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            $termIds = AcademicTerm::query()
                ->where('department_id', $lockedDepartment->id)
                ->lockForUpdate()
                ->pluck('id');

            return $this->deleteRecords($courseIds, $lockedDepartment->id, $termIds);
        });

        $this->deleteStoredFiles($filePaths);
    }

    /**
     * @param  array<int, int>  $courseIds
     * @return array<int, string>
     */
    private function deleteRecords(array $courseIds, ?int $departmentId = null, ?Collection $termIds = null): array
    {
        $termIds ??= collect();
        $majorIds = Major::query()
            ->whereIn('course_id', $courseIds)
            ->pluck('id');
        $studentIds = User::query()
            ->where('role', 'student')
            ->where(function (Builder $query) use ($courseIds, $departmentId, $majorIds): void {
                $query->whereIn('course_id', $courseIds);

                if ($departmentId !== null) {
                    $query->orWhere('department_id', $departmentId);
                }

                if ($majorIds->isNotEmpty()) {
                    $query->orWhereIn('major_id', $majorIds);
                }
            })
            ->pluck('id');
        $moduleIds = Module::query()
            ->where(function (Builder $query) use ($courseIds, $departmentId, $termIds, $majorIds): void {
                $query->whereIn('course_id', $courseIds);

                if ($departmentId !== null) {
                    $query->orWhere('department_id', $departmentId);
                }

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }

                if ($majorIds->isNotEmpty()) {
                    $query->orWhereIn('major_id', $majorIds);
                }
            })
            ->pluck('id');
        $subtopicIds = Subtopic::query()
            ->where(function (Builder $query) use ($moduleIds, $termIds): void {
                $query->whereIn('module_id', $moduleIds);

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }
            })
            ->pluck('id');
        $testIds = Test::query()
            ->where(function (Builder $query) use ($courseIds, $departmentId, $termIds, $subtopicIds, $majorIds): void {
                $query->whereIn('course_id', $courseIds)
                    ->orWhereIn('subtopic_id', $subtopicIds);

                if ($departmentId !== null) {
                    $query->orWhere('department_id', $departmentId);
                }

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }

                if ($majorIds->isNotEmpty()) {
                    $query->orWhereIn('major_id', $majorIds);
                }
            })
            ->pluck('id');
        $enrollmentIds = StudentEnrollment::query()
            ->where(function (Builder $query) use ($courseIds, $departmentId, $termIds, $studentIds, $majorIds): void {
                $query->whereIn('course_id', $courseIds)
                    ->orWhereIn('user_id', $studentIds);

                if ($departmentId !== null) {
                    $query->orWhere('department_id', $departmentId);
                }

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }

                if ($majorIds->isNotEmpty()) {
                    $query->orWhereIn('major_id', $majorIds);
                }
            })
            ->pluck('id');
        $questionBankItems = QuestionBankItem::query()
            ->where(function (Builder $query) use ($courseIds, $subtopicIds): void {
                $query->whereIn('course_id', $courseIds)
                    ->orWhereIn('subtopic_id', $subtopicIds);
            });
        $reviewers = $departmentId === null
            ? collect()
            : Reviewer::query()->where('department_id', $departmentId)->pluck('file_path');
        $majorReviewers = $majorIds->isEmpty()
            ? collect()
            : Reviewer::query()->whereIn('major_id', $majorIds)->pluck('file_path');
        $studentImages = User::query()
            ->whereIn('id', $studentIds)
            ->get(['profile_picture_path', 'background_picture_path'])
            ->flatMap(fn (User $student): array => [
                $student->profile_picture_path,
                $student->background_picture_path,
            ]);
        $filePaths = Module::query()->whereIn('id', $moduleIds)->pluck('logo_path')
            ->merge(Subtopic::query()->whereIn('id', $subtopicIds)->pluck('file_path'))
            ->merge($questionBankItems->pluck('image_path'))
            ->merge($reviewers)
            ->merge($majorReviewers)
            ->merge($studentImages)
            ->filter()
            ->unique()
            ->values()
            ->all();

        Result::query()
            ->where(function (Builder $query) use ($testIds, $enrollmentIds, $studentIds, $termIds): void {
                $query->whereIn('test_id', $testIds)
                    ->orWhereIn('student_enrollment_id', $enrollmentIds)
                    ->orWhereIn('user_id', $studentIds);

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }
            })
            ->delete();
        StudySession::query()
            ->where(function (Builder $query) use ($moduleIds, $subtopicIds, $enrollmentIds, $studentIds, $termIds): void {
                $query->whereIn('module_id', $moduleIds)
                    ->orWhereIn('subtopic_id', $subtopicIds)
                    ->orWhereIn('student_enrollment_id', $enrollmentIds)
                    ->orWhereIn('user_id', $studentIds);

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }
            })
            ->delete();
        Test::query()->whereIn('id', $testIds)->delete();
        $questionBankItems->delete();
        Topic::query()
            ->where(function (Builder $query) use ($courseIds, $termIds): void {
                $query->whereIn('course_id', $courseIds);

                if ($termIds->isNotEmpty()) {
                    $query->orWhereIn('academic_term_id', $termIds);
                }
            })
            ->delete();
        Subtopic::query()->whereIn('id', $subtopicIds)->delete();
        Module::query()->whereIn('id', $moduleIds)->delete();
        StudentEnrollment::query()->whereIn('id', $enrollmentIds)->delete();
        if ($majorIds->isNotEmpty()) {
            Reviewer::query()->whereIn('major_id', $majorIds)->delete();
            Major::query()->whereKey($majorIds)->delete();
        }
        DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', $studentIds)
            ->delete();
        User::query()->whereIn('id', $studentIds)->delete();

        if ($courseIds !== []) {
            DB::table('academic_term_courses')->whereIn('course_id', $courseIds)->delete();
            Course::query()->whereKey($courseIds)->delete();
        }

        if ($termIds->isNotEmpty()) {
            DB::table('academic_term_courses')->whereIn('academic_term_id', $termIds)->delete();
            AcademicTerm::query()->whereKey($termIds)->delete();
        }

        if ($departmentId !== null) {
            Department::query()->whereKey($departmentId)->delete();
        }

        return $filePaths;
    }

    /**
     * @param  array<int, string>  $filePaths
     */
    private function deleteStoredFiles(array $filePaths): void
    {
        if ($filePaths === []) {
            return;
        }

        $disk = Storage::disk('public');
        $existingPaths = array_values(array_filter(
            $filePaths,
            fn (string $filePath): bool => $disk->exists($filePath),
        ));

        if ($existingPaths !== [] && ! $disk->delete($existingPaths)) {
            throw new RuntimeException('Some uploaded files could not be deleted with the college or program records.');
        }
    }
}
