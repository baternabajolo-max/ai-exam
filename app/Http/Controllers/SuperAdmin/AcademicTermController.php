<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Department;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\User;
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
            ->with(['courses' => fn ($query) => $query->orderBy('name')])
            ->orderBy('name')
            ->get();
        $terms = AcademicTerm::query()
            ->with(['department:id,name', 'courses:id,name,department_id'])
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
        $invalidAcademicTermsByDepartment = $terms
            ->filter(fn (AcademicTerm $term): bool => $this->normalizeAcademicYear($term->academic_year) === null)
            ->groupBy('department_id')
            ->map(fn ($departmentTerms): array => $departmentTerms
                ->map(fn (AcademicTerm $term): array => ['academic_year' => $term->academic_year])
                ->all());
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
                    && $term->courses->isNotEmpty()
                    && $latestArchivedTermIdsByDepartment->get($term->department_id) === (int) $term->id
                    && ! in_array((int) $term->department_id, $activeDepartmentIds, true))
                ->map(static fn (AcademicTerm $term): int => (int) $term->id)
                ->values()
                ->all();

        return view('super-admin.academic-terms.index', compact(
            'departments',
            'terms',
            'availableAcademicYearsByDepartment',
            'configuredAcademicYearsByDepartment',
            'invalidAcademicTermsByDepartment',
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
        ]);

        $courseIds = collect($validated['course_ids'])->map(static fn (int|string $id): int => (int) $id);
        $matchingCourses = Department::query()
            ->findOrFail($validated['department_id'])
            ->courses()
            ->whereIn('courses.id', $courseIds)
            ->count();
        if ($matchingCourses !== $courseIds->count()) {
            return back()
                ->withErrors(['course_ids' => 'Choose programs belonging to the selected college.'])
                ->withInput();
        }

        DB::transaction(function () use ($validated, $courseIds): void {
            $term = AcademicTerm::create([
                'department_id' => $validated['department_id'],
                'academic_year' => $validated['academic_year'],
                'starts_on' => $validated['starts_on'] ?? null,
                'ends_on' => $validated['ends_on'] ?? null,
                'status' => AcademicTerm::STATUS_DRAFT,
            ]);
            $term->courses()->sync($courseIds->all());
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term created as a draft. Activate it when its programs are ready.');
    }

    public function activate(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        DB::transaction(function () use ($request, $academicTerm): void {
            Department::query()
                ->whereKey($academicTerm->department_id)
                ->lockForUpdate()
                ->firstOrFail();

            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status !== AcademicTerm::STATUS_ARCHIVED, 404);
            abort_if($term->courses()->doesntExist(), 422, 'Add at least one offered program before activating this term.');

            $archivedAt = now();
            AcademicTerm::query()
                ->where('department_id', $term->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->where('id', '!=', $term->id)
                ->lockForUpdate()
                ->get()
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
            ->with('success', 'Academic term archived. New registrations and study credit for it are closed.');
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
                ->whereKey($academicTerm->department_id)
                ->lockForUpdate()
                ->firstOrFail();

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

            if (AcademicTerm::query()
                ->where('department_id', $term->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->exists()) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Archive the active term for this college before reopening another term.',
                ]);
            }

            if ($term->courses()->doesntExist()) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Add at least one offered program before reopening this term.',
                ]);
            }

            $term->modules()
                ->where('archived_at', $term->archived_at)
                ->where('archived_by', $term->archived_by)
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                ]);

            $term->update([
                'status' => AcademicTerm::STATUS_ACTIVE,
                'activated_at' => $reopenedAt,
                'activated_by' => $request->user()->id,
                'archived_at' => null,
                'archived_by' => null,
            ]);

            $this->enrollApprovedStudents($term, $reopenedAt);
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic term reopened. Previously ended study sessions remain closed.');
    }

    private function archiveTerm(AcademicTerm $term, User $actor, Carbon $archivedAt): void
    {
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
        $offeredCourseIds = $term->courses()->pluck('courses.id');
        $students = User::query()
            ->where('role', 'student')
            ->where('status', 'approved')
            ->where('department_id', $term->department_id)
            ->whereIn('course_id', $offeredCourseIds)
            ->get(['id', 'department_id', 'course_id']);

        StudentEnrollment::query()->insertOrIgnore(
            $students->map(fn (User $student): array => [
                'user_id' => $student->id,
                'department_id' => $student->department_id,
                'course_id' => $student->course_id,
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
