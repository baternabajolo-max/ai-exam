<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Models\QuestionBankItem;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\Topic;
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
        $majorOfferingsByTermAndCourse = DB::table('academic_term_course_majors')
            ->join('majors', 'majors.id', '=', 'academic_term_course_majors.major_id')
            ->whereIn('academic_term_course_majors.academic_term_id', $terms->modelKeys())
            ->orderBy('majors.name')
            ->get([
                'academic_term_course_majors.academic_term_id',
                'academic_term_course_majors.course_id',
                'academic_term_course_majors.major_id',
                'academic_term_course_majors.ended_at',
            ])
            ->groupBy(fn (object $major): string => $major->academic_term_id.':'.$major->course_id)
            ->map(fn ($majors) => $majors->keyBy('major_id'));
        $endedOfferingsByTerm = $terms
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->mapWithKeys(function (AcademicTerm $term) use ($majorOfferingsByTermAndCourse): array {
                $endedOfferings = [];

                foreach ($term->courses as $course) {
                    $majorOfferings = $majorOfferingsByTermAndCourse->get(
                        $term->id.':'.$course->id,
                        collect(),
                    );

                    if ($course->majors->isNotEmpty()) {
                        foreach ($course->majors as $major) {
                            $majorOffering = $majorOfferings->get($major->id);
                            $majorIsEnded = $course->pivot->ended_at !== null
                                || ($majorOffering !== null && $majorOffering->ended_at !== null);

                            if ($majorIsEnded) {
                                $endedOfferings[] = ['course' => $course, 'major' => $major];
                            }
                        }

                        continue;
                    }

                    if ($course->pivot->ended_at !== null) {
                        $endedOfferings[] = ['course' => $course, 'major' => null];
                    }
                }

                return [$term->id => collect($endedOfferings)];
            })
            ->filter(fn ($offerings): bool => $offerings->isNotEmpty());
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
        $existingAcademicTermsByDepartmentYear = [];
        foreach ($terms as $term) {
            $academicYear = $this->normalizeAcademicYear($term->academic_year);
            if ($academicYear !== null) {
                $existingAcademicTermsByDepartmentYear[$term->department_id][$academicYear] = [
                    'course_ids' => array_map('intval', $term->courses->modelKeys()),
                    'status' => $term->status,
                    'major_ids_by_course' => $term->courses
                        ->mapWithKeys(function (Course $course) use ($majorOfferingsByTermAndCourse, $term): array {
                            $majorOfferings = $majorOfferingsByTermAndCourse->get(
                                $term->id.':'.$course->id,
                                collect(),
                            );

                            return [$course->id => $course->pivot->majors_restricted
                                ? $majorOfferings->keys()
                                    ->map(static fn (int|string $majorId): int => (int) $majorId)
                                    ->values()
                                    ->all()
                                : array_map('intval', $course->majors->modelKeys())];
                        })
                        ->all(),
                ];
            }
        }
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
            'majorOfferingsByTermAndCourse',
            'endedOfferingsByTerm',
            'availableAcademicYearsByDepartment',
            'existingAcademicTermsByDepartmentYear',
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
                    'academic_year' => 'Batch creation is paused until the pending system update is completed.',
                ])
                ->withInput();
        }

        $departmentId = filter_var($request->input('department_id'), FILTER_VALIDATE_INT);
        if ($departmentId === false || $departmentId === null
            || ! Department::query()->whereKey($departmentId)->exists()) {
            return back()
                ->withErrors([
                    'department_id' => 'Select an existing college before creating an academic batch.',
                ])
                ->withInput();
        }

        $availableAcademicYears = $departmentId === false || $departmentId === null
            ? []
            : $this->availableAcademicYears((int) $departmentId);

        if ($availableAcademicYears === null) {
            return back()
                ->withErrors([
                    'academic_year' => 'Review the existing invalid academic-year record for this college before creating another batch.',
                ])
                ->withInput();
        }

        $validated = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'academic_year' => [
                'required',
                'regex:/^\d{4}-\d{4}$/',
                Rule::in($availableAcademicYears),
            ],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'course_ids' => ['sometimes', 'array', 'min:1'],
            'course_ids.*' => ['required', 'integer', 'distinct', 'exists:courses,id'],
            'major_ids' => ['sometimes', 'array'],
            'major_ids.*' => ['array'],
            'major_ids.*.*' => ['required', 'integer', 'distinct', 'exists:majors,id'],
        ]);

        $courseIds = collect($validated['course_ids'] ?? [])
            ->map(static fn (int|string $id): int => (int) $id);
        $selectedMajorIdsByCourse = collect($validated['major_ids'] ?? [])
            ->map(fn (array $majorIds): array => collect($majorIds)
                ->map(static fn (int|string $majorId): int => (int) $majorId)
                ->values()
                ->all());
        $selectedMajorCourseIds = $selectedMajorIdsByCourse
            ->filter(fn (array $majorIds): bool => $majorIds !== [])
            ->keys()
            ->map(static fn (int|string $courseId): int => (int) $courseId);

        if ($courseIds->isEmpty() && $selectedMajorCourseIds->isEmpty()) {
            throw ValidationException::withMessages([
                'course_ids' => 'Choose at least one program or an unoffered major to add.',
            ]);
        }

        $selectedCourseIds = $courseIds->merge($selectedMajorCourseIds)->unique()->values();
        $selectedCourses = Department::query()
            ->findOrFail($validated['department_id'])
            ->courses()
            ->whereIn('courses.id', $selectedCourseIds)
            ->with('majors:id,course_id,name')
            ->get()
            ->keyBy('id');
        if ($selectedCourses->count() !== $selectedCourseIds->count()) {
            return back()
                ->withErrors(['course_ids' => 'Choose programs or majors belonging to the selected college.'])
                ->withInput();
        }

        foreach ($selectedCourses as $course) {
            $majorIds = $selectedMajorIdsByCourse->get((string) $course->id, []);
            if (array_diff($majorIds, $course->majors->modelKeys()) !== []) {
                throw ValidationException::withMessages([
                    'major_ids.'.$course->id => 'Choose majors belonging to '.$course->name.'.',
                ]);
            }

            if ($courseIds->contains($course->id)
                && $course->majors->isNotEmpty()
                && $majorIds === []) {
                throw ValidationException::withMessages([
                    'major_ids.'.$course->id => 'Choose at least one major for '.$course->name.'.',
                ]);
            }
        }

        $successMessage = DB::transaction(function () use (
            $validated,
            $courseIds,
            $selectedCourses,
            $selectedMajorIdsByCourse,
            $selectedMajorCourseIds,
        ): string {
            Department::query()
                ->whereKey($validated['department_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $term = AcademicTerm::query()
                ->where('department_id', $validated['department_id'])
                ->where('academic_year', $validated['academic_year'])
                ->lockForUpdate()
                ->first();

            if ($term?->status === AcademicTerm::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'academic_year' => 'Programs cannot be added to an ended academic batch.',
                ]);
            }

            $existingTermCourses = $term === null
                ? collect()
                : $term->courses()
                    ->with('majors:id,course_id,name')
                    ->get()
                    ->keyBy('id');
            $existingCourseIds = $existingTermCourses->keys()
                ->map(static fn (int|string $courseId): int => (int) $courseId)
                ->all();
            if (array_intersect($courseIds->all(), $existingCourseIds) !== []) {
                throw ValidationException::withMessages([
                    'course_ids' => 'Choose programs that are not already included in this academic batch.',
                ]);
            }

            $majorCourseIdsOutsideTerm = $selectedMajorCourseIds
                ->diff($courseIds)
                ->diff($existingCourseIds);
            if ($majorCourseIdsOutsideTerm->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'major_ids' => 'Choose majors only for programs included in this batch.',
                ]);
            }

            foreach ($selectedMajorCourseIds as $courseId) {
                if (! $existingTermCourses->has($courseId)) {
                    continue;
                }

                $course = $selectedCourses->get($courseId);
                $existingCourse = $existingTermCourses->get($courseId);
                $offeredMajorIds = $existingCourse->pivot->majors_restricted
                    ? DB::table('academic_term_course_majors')
                        ->where('academic_term_id', $term->id)
                        ->where('course_id', $courseId)
                        ->pluck('major_id')
                        ->map(static fn (int|string $majorId): int => (int) $majorId)
                        ->all()
                    : array_map('intval', $course->majors->modelKeys());
                $alreadyOfferedMajorIds = array_intersect(
                    $selectedMajorIdsByCourse->get((string) $courseId, []),
                    $offeredMajorIds,
                );

                if ($alreadyOfferedMajorIds !== []) {
                    throw ValidationException::withMessages([
                        'major_ids.'.$courseId => 'Choose only majors that are not already included in this batch.',
                    ]);
                }
            }

            $isNewTerm = $term === null;
            if ($isNewTerm) {
                $term = AcademicTerm::create([
                    'department_id' => $validated['department_id'],
                    'academic_year' => $validated['academic_year'],
                    'starts_on' => $validated['starts_on'] ?? null,
                    'ends_on' => $validated['ends_on'] ?? null,
                    'status' => AcademicTerm::STATUS_DRAFT,
                ]);
            } else {
                $term->update([
                    'starts_on' => $validated['starts_on'] ?? $term->starts_on?->toDateString(),
                    'ends_on' => $validated['ends_on'] ?? $term->ends_on?->toDateString(),
                ]);
            }

            if ($courseIds->isNotEmpty()) {
                $term->courses()->attach($courseIds->mapWithKeys(
                    fn (int $courseId): array => [$courseId => [
                        'majors_restricted' => $selectedCourses->get($courseId)->majors->isNotEmpty(),
                    ]],
                )->all());
            }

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

            if ($term->status === AcademicTerm::STATUS_ACTIVE) {
                $enrolledAt = now();
                foreach ($courseIds->merge($selectedMajorCourseIds)->unique() as $courseId) {
                    $this->enrollApprovedStudents($term, $enrolledAt, $courseId);
                }
            }

            if ($isNewTerm) {
                return 'Academic batch created as a draft. Activate it when its programs are ready.';
            }

            if ($courseIds->isEmpty()) {
                return $term->status === AcademicTerm::STATUS_ACTIVE
                    ? 'Majors added to the active academic batch.'
                    : 'Majors added to the existing draft academic batch.';
            }

            if ($selectedMajorCourseIds->isNotEmpty()) {
                return $term->status === AcademicTerm::STATUS_ACTIVE
                    ? 'Programs and majors added to the active academic batch.'
                    : 'Programs and majors added to the existing draft academic batch.';
            }

            return $term->status === AcademicTerm::STATUS_ACTIVE
                ? 'Programs added to the active academic batch.'
                : 'Programs added to the existing draft academic batch.';
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', $successMessage);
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
                    'academic_term' => 'This batch has an invalid academic year and cannot be activated.',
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
                    'academic_term' => 'End the active academic year before activating a batch for a different year. This batch remains a draft.',
                ]);
            }

            abort_if(
                $term->activeCourses()->doesntExist(),
                422,
                'Keep at least one program active before activating this batch.',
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
            ->with('success', 'Academic batch activated. Its programs are now available for student registration.');
    }

    public function endMajor(
        Request $request,
        AcademicTerm $academicTerm,
        Course $course,
        Major $major,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $academicTerm, $course, $major): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status === AcademicTerm::STATUS_ACTIVE, 404);
            abort_unless((int) $course->department_id === (int) $term->department_id, 404);
            abort_unless((int) $major->course_id === (int) $course->id, 404);

            $programOffering = DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            abort_if(
                $programOffering === null || $programOffering->ended_at !== null,
                404,
            );

            $majorOffering = DB::table('academic_term_course_majors')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->where('major_id', $major->id)
                ->lockForUpdate()
                ->first();
            $isActive = $majorOffering === null
                ? ! $programOffering->majors_restricted
                : $majorOffering->ended_at === null;

            abort_unless($isActive, 404);

            $endedAt = now();
            if ($majorOffering === null) {
                DB::table('academic_term_course_majors')->insert([
                    'academic_term_id' => $term->id,
                    'course_id' => $course->id,
                    'major_id' => $major->id,
                    'ended_at' => $endedAt,
                    'ended_by' => $request->user()->id,
                    'created_at' => $endedAt,
                    'updated_at' => $endedAt,
                ]);
            } else {
                DB::table('academic_term_course_majors')
                    ->where('academic_term_id', $term->id)
                    ->where('course_id', $course->id)
                    ->where('major_id', $major->id)
                    ->update([
                        'ended_at' => $endedAt,
                        'ended_by' => $request->user()->id,
                        'updated_at' => $endedAt,
                    ]);
            }

            $activeEnrollments = $term->enrollments()
                ->where('course_id', $course->id)
                ->where('major_id', $major->id)
                ->where('status', StudentEnrollment::STATUS_ACTIVE)
                ->get(['id', 'user_id']);
            $enrollmentIds = $activeEnrollments->modelKeys();

            if ($enrollmentIds !== []) {
                StudentEnrollment::query()
                    ->whereKey($enrollmentIds)
                    ->update([
                        'status' => StudentEnrollment::STATUS_COMPLETED,
                        'ended_at' => $endedAt,
                        'updated_at' => $endedAt,
                    ]);

                StudySession::query()
                    ->where('academic_term_id', $term->id)
                    ->whereIn('student_enrollment_id', $enrollmentIds)
                    ->whereNull('ended_at')
                    ->update([
                        'ended_at' => $endedAt,
                        'pause_reason' => 'major_ended',
                        'updated_at' => $endedAt,
                    ]);

                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))
                        ->table(config('session.table'))
                        ->whereIn('user_id', $activeEnrollments->pluck('user_id')->unique())
                        ->delete();
                }
            }

            $term->modules()
                ->where('course_id', $course->id)
                ->where('major_id', $major->id)
                ->whereNull('archived_at')
                ->update([
                    'archived_at' => $endedAt,
                    'archived_by' => $request->user()->id,
                ]);

            $this->archiveQuestionBankContent(
                $term,
                [$course->id],
                $request->user(),
                $endedAt,
                'major',
                $major->id,
            );
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', $course->name.' — '.$major->name.' ended for this academic batch.');
    }

    public function activateMajor(
        AcademicTerm $academicTerm,
        Course $course,
        Major $major,
    ): RedirectResponse {
        DB::transaction(function () use ($academicTerm, $course, $major): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status === AcademicTerm::STATUS_ACTIVE, 404);
            abort_unless((int) $course->department_id === (int) $term->department_id, 404);
            abort_unless((int) $major->course_id === (int) $course->id, 404);

            $programOffering = DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            abort_if($programOffering === null, 404);

            $majorOffering = DB::table('academic_term_course_majors')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->where('major_id', $major->id)
                ->lockForUpdate()
                ->first();
            $isAlreadyActive = $programOffering->ended_at === null
                && ($majorOffering === null
                    ? ! $programOffering->majors_restricted
                    : $majorOffering->ended_at === null);

            abort_if($isAlreadyActive, 404);

            $activatedAt = now();
            $previouslyEndedAt = $majorOffering?->ended_at
                ?? $programOffering->ended_at;

            if ($programOffering->ended_at !== null) {
                $programEndedAt = Carbon::parse($programOffering->ended_at);
                $programEndedBy = $programOffering->ended_by;
                $allMajorIds = $course->majors()->lockForUpdate()->pluck('majors.id');

                if (! $programOffering->majors_restricted) {
                    $programOffering->majors_restricted = true;
                }

                foreach ($allMajorIds as $courseMajorId) {
                    DB::table('academic_term_course_majors')->insertOrIgnore([
                        'academic_term_id' => $term->id,
                        'course_id' => $course->id,
                        'major_id' => $courseMajorId,
                        'ended_at' => $programEndedAt,
                        'ended_by' => $programEndedBy,
                        'created_at' => $programEndedAt,
                        'updated_at' => $programEndedAt,
                    ]);
                }
                DB::table('academic_term_course_majors')
                    ->where('academic_term_id', $term->id)
                    ->where('course_id', $course->id)
                    ->whereNull('ended_at')
                    ->update([
                        'ended_at' => $programEndedAt,
                        'ended_by' => $programEndedBy,
                        'updated_at' => $programEndedAt,
                    ]);

                DB::table('academic_term_courses')
                    ->where('academic_term_id', $term->id)
                    ->where('course_id', $course->id)
                    ->update([
                        'ended_at' => null,
                        'ended_by' => null,
                        'majors_restricted' => true,
                        'updated_at' => $activatedAt,
                    ]);

                $previouslyEndedAt = $majorOffering?->ended_at
                    ?? $programOffering->ended_at;

                $term->modules()
                    ->where('course_id', $course->id)
                    ->whereNull('major_id')
                    ->where('archived_at', $programOffering->ended_at)
                    ->update([
                        'archived_at' => null,
                        'archived_by' => null,
                    ]);
                $majorModuleArchiveTimes = collect([
                    $programOffering->ended_at,
                    $majorOffering?->ended_at,
                ])->filter()->unique()->all();
                $term->modules()
                    ->where('course_id', $course->id)
                    ->where('major_id', $major->id)
                    ->whereIn('archived_at', $majorModuleArchiveTimes)
                    ->update([
                        'archived_at' => null,
                        'archived_by' => null,
                    ]);

                $this->restoreQuestionBankContent(
                    [$course->id],
                    'program',
                    (string) $programOffering->ended_at,
                    $major->id,
                    true,
                );
                $this->restoreQuestionBankContent(
                    [$course->id],
                    'major',
                    (string) ($majorOffering?->ended_at ?? $programOffering->ended_at),
                    $major->id,
                );
            } elseif ($majorOffering !== null) {
                $term->modules()
                    ->where('course_id', $course->id)
                    ->where('major_id', $major->id)
                    ->where('archived_at', $majorOffering->ended_at)
                    ->update([
                        'archived_at' => null,
                        'archived_by' => null,
                    ]);

                $this->restoreQuestionBankContent(
                    [$course->id],
                    'major',
                    (string) $majorOffering->ended_at,
                    $major->id,
                );
            }

            $majorOfferingExists = DB::table('academic_term_course_majors')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->where('major_id', $major->id)
                ->exists();
            if ($majorOfferingExists) {
                DB::table('academic_term_course_majors')
                    ->where('academic_term_id', $term->id)
                    ->where('course_id', $course->id)
                    ->where('major_id', $major->id)
                    ->update([
                        'ended_at' => null,
                        'ended_by' => null,
                        'updated_at' => $activatedAt,
                    ]);
            } else {
                DB::table('academic_term_course_majors')->insert([
                    'academic_term_id' => $term->id,
                    'course_id' => $course->id,
                    'major_id' => $major->id,
                    'created_at' => $activatedAt,
                    'updated_at' => $activatedAt,
                ]);
            }

            $this->enrollApprovedStudents(
                $term,
                $activatedAt,
                $course->id,
                $previouslyEndedAt === null ? null : (string) $previouslyEndedAt,
                $major->id,
            );
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', $course->name.' — '.$major->name.' activated for this academic batch.');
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

            $this->archiveQuestionBankContent(
                $term,
                [$course->id],
                $request->user(),
                $endedAt,
                'program',
            );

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
            ->with('success', 'Program ended for this academic batch. Its student and learning history has been preserved.');
    }

    public function activateProgram(AcademicTerm $academicTerm, Course $course): RedirectResponse
    {
        DB::transaction(function () use ($academicTerm, $course): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            abort_unless($term->status === AcademicTerm::STATUS_ACTIVE, 404);

            $offering = DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            abort_if($offering === null || $offering->ended_at === null, 404);

            $activatedAt = now();
            DB::table('academic_term_courses')
                ->where('academic_term_id', $term->id)
                ->where('course_id', $course->id)
                ->whereNotNull('ended_at')
                ->update([
                    'ended_at' => null,
                    'ended_by' => null,
                    'updated_at' => $activatedAt,
                ]);

            $term->modules()
                ->where('course_id', $course->id)
                ->where('archived_at', $offering->ended_at)
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                ]);

            $this->restoreQuestionBankContent(
                [$course->id],
                'program',
                (string) $offering->ended_at,
            );

            $this->enrollApprovedStudents(
                $term,
                $activatedAt,
                $course->id,
                (string) $offering->ended_at,
            );
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Program activated for this academic batch. Its student and learning history has been preserved.');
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
            ->with('success', 'Academic batch ended. New registrations and study credit for it are closed.');
    }

    public function destroy(AcademicTerm $academicTerm): RedirectResponse
    {
        DB::transaction(function () use ($academicTerm): void {
            Department::query()->whereKey($academicTerm->department_id)->lockForUpdate()->firstOrFail();
            $term = AcademicTerm::query()->whereKey($academicTerm->id)->lockForUpdate()->firstOrFail();

            if ($term->status === AcademicTerm::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Archive this active batch before deleting it.',
                ]);
            }

            if ($this->hasTermActivity($term)) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This batch cannot be deleted because learning or assessment activity is attached.',
                ]);
            }

            $term->enrollments()->delete();
            $term->courses()->detach();
            $term->delete();
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic batch deleted. Its enrollments and program offerings were removed.');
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
                    'academic_term' => 'Batch reopening is paused until the pending system update is completed.',
                ]);
            }

            if ($term->status !== AcademicTerm::STATUS_ARCHIVED) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Only archived batches can be reopened.',
                ]);
            }

            if ($this->normalizeAcademicYear($term->academic_year) === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This batch has an invalid academic-year value and cannot be reopened.',
                ]);
            }

            if ($term->archived_at === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'This batch has no archive record and cannot be reopened.',
                ]);
            }

            $termArchivedAt = $term->archived_at;
            $termAcademicYear = $this->normalizeAcademicYear($term->academic_year);
            $activeTerms = AcademicTerm::query()
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($activeTerms->contains('department_id', $term->department_id)) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Archive the active batch for this college before reopening another batch.',
                ]);
            }

            if ($activeTerms->contains(
                fn (AcademicTerm $activeTerm): bool => $this->normalizeAcademicYear($activeTerm->academic_year)
                    !== $termAcademicYear,
            )) {
                throw ValidationException::withMessages([
                    'academic_term' => 'End the active academic year before reopening a batch for a different year.',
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
                    'academic_term' => 'Only the most recently archived batch for this college can be reopened.',
                ]);
            }

            if ($term->activeCourses()->doesntExist()) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Keep at least one program active before reopening this batch.',
                ]);
            }

            $term->modules()
                ->where('archived_at', $term->archived_at)
                ->where('archived_by', $term->archived_by)
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                ]);

            $this->restoreQuestionBankContent(
                $term->courses()->pluck('courses.id')->all(),
                'academic_term',
                $termArchivedAt,
            );

            $term->update([
                'status' => AcademicTerm::STATUS_ACTIVE,
                'activated_at' => $reopenedAt,
                'activated_by' => $request->user()->id,
                'archived_at' => null,
                'archived_by' => null,
            ]);

            $activeOfferingsByCourse = $term->activeCourses()->get()->keyBy('id');
            $majorOfferingsByCourse = DB::table('academic_term_course_majors')
                ->where('academic_term_id', $term->id)
                ->get(['course_id', 'major_id', 'ended_at'])
                ->groupBy('course_id')
                ->map(fn ($majorOfferings) => $majorOfferings->keyBy('major_id'));
            $eligibleEnrollmentIds = $term->enrollments()
                ->whereIn('course_id', $activeOfferingsByCourse->keys())
                ->where('status', StudentEnrollment::STATUS_COMPLETED)
                ->where('ended_at', $termArchivedAt)
                ->whereHas('student', fn (Builder $query) => $query
                    ->where('role', 'student')
                    ->where('status', 'approved'))
                ->get(['id', 'course_id', 'major_id'])
                ->filter(function (StudentEnrollment $enrollment) use (
                    $activeOfferingsByCourse,
                    $majorOfferingsByCourse,
                ): bool {
                    $programOffering = $activeOfferingsByCourse->get($enrollment->course_id);
                    $majorOffering = $enrollment->major_id === null
                        ? null
                        : $majorOfferingsByCourse
                            ->get($enrollment->course_id, collect())
                            ->get($enrollment->major_id);

                    return $programOffering !== null
                        && ($majorOffering !== null
                            ? $majorOffering->ended_at === null
                            : ! $programOffering->pivot->majors_restricted);
                })
                ->modelKeys();
            if ($eligibleEnrollmentIds !== []) {
                StudentEnrollment::query()
                    ->whereKey($eligibleEnrollmentIds)
                    ->update([
                        'status' => StudentEnrollment::STATUS_ACTIVE,
                        'ended_at' => null,
                        'updated_at' => $reopenedAt,
                    ]);
            }

            $this->enrollApprovedStudents($term, $reopenedAt);
        });

        return redirect()->route('super-admin.academic-terms.index')
            ->with('success', 'Academic batch reopened. Previously ended study sessions remain closed.');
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

        $this->archiveQuestionBankContent(
            $term,
            $term->courses()->pluck('courses.id')->all(),
            $actor,
            $archivedAt,
            'academic_term',
        );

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

    /**
     * @param  list<int>  $courseIds
     */
    private function archiveQuestionBankContent(
        AcademicTerm $term,
        array $courseIds,
        User $actor,
        Carbon $archivedAt,
        string $archiveSource,
        ?int $majorId = null,
    ): void {
        $activeTopics = Topic::query()
            ->whereIn('course_id', $courseIds)
            ->where('is_folder', true)
            ->whereNull('archived_at')
            ->where(fn (Builder $query) => $query
                ->whereNull('academic_term_id')
                ->orWhere('academic_term_id', $term->id))
            ->get(['id', 'major_id']);

        $activeTopicIds = $activeTopics->modelKeys();
        $topicsToArchive = $majorId === null
            ? $activeTopics
            : $activeTopics->where('major_id', $majorId);
        $topicIdsToArchive = $topicsToArchive->modelKeys();

        Topic::query()
            ->whereKey($topicIdsToArchive)
            ->update([
                'academic_term_id' => $term->id,
                'archived_at' => $archivedAt,
                'archived_by' => $actor->id,
                'archive_source' => $archiveSource,
            ]);

        QuestionBankItem::query()
            ->whereIn('course_id', $courseIds)
            ->whereNull('archived_at')
            ->where(function (Builder $query) use (
                $majorId,
                $activeTopicIds,
                $topicIdsToArchive,
            ): void {
                if ($majorId === null) {
                    $query->whereIn('topic_id', $activeTopicIds)
                        ->orWhereNull('topic_id');

                    return;
                }

                $query->whereIn('topic_id', $topicIdsToArchive)
                    ->orWhere(function (Builder $majorQuery) use ($majorId, $activeTopicIds): void {
                        $majorQuery->where('major_id', $majorId)
                            ->where(fn (Builder $topicQuery) => $topicQuery
                                ->whereNull('topic_id')
                                ->orWhereIn('topic_id', $activeTopicIds));
                    });
            })
            ->update([
                'archived_at' => $archivedAt,
                'archived_by' => $actor->id,
                'archive_source' => $archiveSource,
            ]);
    }

    /**
     * @param  list<int>  $courseIds
     */
    private function restoreQuestionBankContent(
        array $courseIds,
        string $archiveSource,
        Carbon|string $archivedAt,
        ?int $majorId = null,
        bool $includeShared = false,
    ): void {
        $topicsToRestore = Topic::query()
            ->whereIn('course_id', $courseIds)
            ->where('archive_source', $archiveSource)
            ->where('archived_at', $archivedAt)
            ->when($majorId !== null, fn ($query) => $query->where(function (Builder $scopeQuery) use (
                $majorId,
                $includeShared,
            ): void {
                $scopeQuery->where('major_id', $majorId);

                if ($includeShared) {
                    $scopeQuery->orWhereNull('major_id');
                }
            }))
            ->get(['id']);
        $topicIdsToRestore = $topicsToRestore->modelKeys();

        Topic::query()
            ->whereKey($topicIdsToRestore)
            ->update([
                'archived_at' => null,
                'archived_by' => null,
                'archive_source' => null,
            ]);

        QuestionBankItem::query()
            ->whereIn('course_id', $courseIds)
            ->where('archive_source', $archiveSource)
            ->where('archived_at', $archivedAt)
            ->when($majorId !== null, fn ($query) => $query->where(function (Builder $scopeQuery) use (
                $majorId,
                $includeShared,
                $topicIdsToRestore,
            ): void {
                $scopeQuery->where('major_id', $majorId)
                    ->orWhereIn('topic_id', $topicIdsToRestore);

                if ($includeShared) {
                    $scopeQuery->orWhere(function (Builder $sharedQuery): void {
                        $sharedQuery->whereNull('major_id')
                            ->whereNull('topic_id');
                    });
                }
            }))
            ->update([
                'archived_at' => null,
                'archived_by' => null,
                'archive_source' => null,
            ]);
    }

    private function enrollApprovedStudents(
        AcademicTerm $term,
        Carbon $enrolledAt,
        ?int $courseId = null,
        ?string $previouslyEndedAt = null,
        ?int $majorId = null,
    ): void {
        $offeredCoursesQuery = $term->activeCourses();
        if ($courseId !== null) {
            $offeredCoursesQuery->where('courses.id', $courseId);
        }
        $offeredCourses = $offeredCoursesQuery->get();
        $majorOfferingsByCourse = DB::table('academic_term_course_majors')
            ->where('academic_term_id', $term->id)
            ->get(['course_id', 'major_id', 'ended_at'])
            ->groupBy('course_id')
            ->map(fn ($majorOfferings) => $majorOfferings->keyBy('major_id'));
        $studentsQuery = User::query()
            ->where('role', 'student')
            ->where('status', 'approved')
            ->where('department_id', $term->department_id)
            ->whereIn('course_id', $offeredCourses->modelKeys());
        if ($majorId !== null) {
            $studentsQuery->where('major_id', $majorId);
        }
        $students = $studentsQuery->get(['id', 'department_id', 'course_id', 'major_id']);

        $eligibleStudents = $students->filter(
            function (User $student) use ($offeredCourses, $majorOfferingsByCourse): bool {
                $offering = $offeredCourses->firstWhere('id', $student->course_id);
                $majorOffering = $student->major_id === null
                    ? null
                    : $majorOfferingsByCourse
                        ->get($student->course_id, collect())
                        ->get($student->major_id);

                return $offering !== null
                    && ($majorOffering !== null
                        ? $majorOffering->ended_at === null
                        : ! $offering->pivot->majors_restricted);
            },
        );

        if ($eligibleStudents->isEmpty()) {
            return;
        }

        if ($courseId !== null && $previouslyEndedAt !== null) {
            $endedEnrollments = StudentEnrollment::query()
                ->where('academic_term_id', $term->id)
                ->where('course_id', $courseId)
                ->where('status', StudentEnrollment::STATUS_COMPLETED)
                ->where('ended_at', $previouslyEndedAt)
                ->whereIn('user_id', $eligibleStudents->modelKeys());
            if ($majorId !== null) {
                $endedEnrollments->where('major_id', $majorId);
            }
            $endedEnrollments->update([
                'status' => StudentEnrollment::STATUS_ACTIVE,
                'ended_at' => null,
                'updated_at' => $enrolledAt,
            ]);
        }

        StudentEnrollment::query()->insertOrIgnore(
            $eligibleStudents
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
