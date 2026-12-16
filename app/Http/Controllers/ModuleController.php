<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessMathPdfJob;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Module;
use App\Models\Result;
use App\Models\StudentNotification;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\User;
use App\Notifications\SubtopicNeedsRevisionNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class ModuleController extends Controller
{
    public function adminIndex(Request $request): View
    {
        $validated = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:shared|[1-9][0-9]*))?$/'],
            'archive' => ['nullable', 'boolean'],
            'academic_year' => ['nullable', 'string', 'max:20'],
        ]);
        $archiveView = (bool) ($validated['archive'] ?? false);

        $departments = Department::query()->orderBy('name')->get(['id', 'name']);
        $selectedDepartmentId = isset($validated['department_id'])
            ? (int) $validated['department_id']
            : null;
        $allCourses = Course::query()
            ->with('majors:id,course_id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);
        $allProgramOptions = [];
        foreach ($allCourses as $course) {
            if ($course->majors->isEmpty()) {
                $allProgramOptions[] = [
                    'value' => (string) $course->id,
                    'label' => $course->name,
                    'course_id' => $course->id,
                    'department_id' => $course->department_id,
                    'major_id' => null,
                    'scope' => 'program',
                ];

                continue;
            }

            foreach ($course->majors as $major) {
                $allProgramOptions[] = [
                    'value' => $course->id.':'.$major->id,
                    'label' => $course->name.' — '.$major->name,
                    'course_id' => $course->id,
                    'department_id' => $course->department_id,
                    'major_id' => $major->id,
                    'scope' => 'major',
                ];
            }

            $allProgramOptions[] = [
                'value' => $course->id.':shared',
                'label' => $course->name.' — Shared across majors',
                'course_id' => $course->id,
                'department_id' => $course->department_id,
                'major_id' => null,
                'scope' => 'shared',
            ];
        }
        $programOptions = collect($allProgramOptions)
            ->when($selectedDepartmentId !== null, fn ($options) => $options
                ->where('department_id', $selectedDepartmentId))
            ->values()
            ->all();

        $selectedProgramScope = $validated['program_scope'] ?? null;
        abort_if($selectedProgramScope !== null && $selectedDepartmentId === null, 404);
        $selectedOption = $selectedProgramScope === null
            ? null
            : collect($programOptions)->firstWhere('value', $selectedProgramScope);
        abort_if($selectedProgramScope !== null && $selectedOption === null, 404);

        $selectedCourseId = $selectedOption['course_id'] ?? null;
        $selectedMajorId = $selectedOption['major_id'] ?? null;
        $selectedScopeKind = $selectedOption['scope'] ?? 'all';

        $applyModuleFilters = static function (Builder $query) use (
            $selectedDepartmentId,
            $selectedCourseId,
            $selectedMajorId,
            $selectedScopeKind,
        ): void {
            $query
                ->when($selectedDepartmentId !== null, fn ($query) => $query->where('department_id', $selectedDepartmentId))
                ->when($selectedCourseId !== null, fn ($query) => $query->where('course_id', $selectedCourseId))
                ->when(in_array($selectedScopeKind, ['program', 'shared'], true), fn ($query) => $query->whereNull('major_id'))
                ->when($selectedScopeKind === 'major', fn ($query) => $query->where(function ($majorQuery) use ($selectedMajorId): void {
                    $majorQuery->whereNull('major_id')
                        ->orWhere('major_id', $selectedMajorId);
                }));
        };
        $academicYears = collect();
        $hasLegacyArchivedModules = false;
        if ($archiveView) {
            $academicYears = AcademicTerm::query()
                ->whereHas('modules', fn (Builder $query) => $query->whereNotNull('archived_at'))
                ->orderByDesc('academic_year')
                ->pluck('academic_year')
                ->unique()
                ->values();
            $hasLegacyArchivedModules = Module::query()
                ->whereNotNull('archived_at')
                ->whereNull('academic_term_id')
                ->exists();
        }
        $selectedAcademicYear = $validated['academic_year'] ?? null;
        abort_if(
            $archiveView
                && $selectedAcademicYear !== null
                && ! ($selectedAcademicYear === 'legacy' && $hasLegacyArchivedModules)
                && ! $academicYears->contains($selectedAcademicYear),
            404,
        );

        $modules = Module::query()
            ->with([
                'department:id,name',
                'course:id,name',
                'major:id,name',
                'creator:id,name',
                'academicTerm:id,academic_year',
            ])
            ->withCount('subtopics')
            ->when($archiveView, function (Builder $query) use ($applyModuleFilters, $selectedAcademicYear): void {
                $query->whereNotNull('archived_at');
                $applyModuleFilters($query);
                if ($selectedAcademicYear === 'legacy') {
                    $query->whereNull('academic_term_id');
                } elseif ($selectedAcademicYear !== null) {
                    $query->whereHas('academicTerm', fn ($termQuery) => $termQuery
                        ->where('academic_year', $selectedAcademicYear));
                }
            }, function (Builder $query) use ($applyModuleFilters): void {
                $query->whereNull('archived_at');
                $applyModuleFilters($query);
            })
            ->latest()
            ->get();

        $topicCount = (int) Subtopic::query()
            ->whereIn('module_id', $modules->modelKeys())
            ->count();
        $flaggedTopicCount = (int) Subtopic::query()
            ->whereIn('module_id', $modules->modelKeys())
            ->where('needs_revision', true)
            ->count();

        return view('super-admin.modules.index', compact(
            'departments',
            'selectedDepartmentId',
            'programOptions',
            'modules',
            'selectedProgramScope',
            'topicCount',
            'flaggedTopicCount',
            'allProgramOptions',
            'archiveView',
            'academicYears',
            'hasLegacyArchivedModules',
            'selectedAcademicYear',
        ));
    }

    public function adminShow(Module $module): View
    {
        $module->load([
            'department:id,name',
            'course:id,name',
            'creator:id,name',
            'subtopics' => fn ($query) => $query->orderBy('title'),
        ]);
        $subtopicIds = $module->subtopics->modelKeys();
        $students = $module->course_id === null
            ? collect()
            : User::query()
                ->where('role', 'student')
                ->where('department_id', $module->department_id)
                ->where('course_id', $module->course_id)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'student_id_number', 'profile_picture_path', 'total_points', 'last_active_at']);

        $attemptStatsByStudentTopic = collect();
        $studyTimeStatsByStudentTopic = collect();

        if ($students->isNotEmpty() && $subtopicIds !== []) {
            $attemptStatsByStudentTopic = Result::query()
                ->join('tests', 'tests.id', '=', 'results.test_id')
                ->whereIn('results.user_id', $students->modelKeys())
                ->whereIn('tests.subtopic_id', $subtopicIds)
                ->where('tests.department_id', $module->department_id)
                ->where('tests.course_id', $module->course_id)
                ->where('tests.is_general', false)
                ->where('results.total_questions', '>', 0)
                ->selectRaw('results.user_id, tests.subtopic_id')
                ->selectRaw('SUM(ROUND(results.score * 50.0 / results.total_questions, 2)) as total_points')
                ->selectRaw('SUM(results.score * 100.0 / results.total_questions) as score_percentage_sum')
                ->selectRaw('MAX(results.score * 100.0 / results.total_questions) as best_score')
                ->selectRaw('COUNT(*) as quiz_attempts')
                ->selectRaw('MAX(results.created_at) as last_quiz_at')
                ->groupBy('results.user_id', 'tests.subtopic_id')
                ->get()
                ->groupBy('user_id')
                ->map(fn (Collection $topicStats): Collection => $topicStats->keyBy('subtopic_id'));

            $studyTimeStatsByStudentTopic = StudySession::query()
                ->where('module_id', $module->id)
                ->whereIn('user_id', $students->modelKeys())
                ->whereIn('subtopic_id', $subtopicIds)
                ->selectRaw('user_id, subtopic_id, SUM(active_seconds) as active_seconds')
                ->selectRaw('MAX(last_heartbeat_at) as last_session_at')
                ->groupBy('user_id', 'subtopic_id')
                ->get()
                ->groupBy('user_id')
                ->map(fn (Collection $topicStats): Collection => $topicStats->keyBy('subtopic_id'));
        }

        $studentRows = $students->map(function (User $student) use (
            $attemptStatsByStudentTopic,
            $studyTimeStatsByStudentTopic,
            $module,
        ): array {
            $attemptsByTopic = $attemptStatsByStudentTopic->get($student->id, collect());
            $studyTimeByTopic = $studyTimeStatsByStudentTopic->get($student->id, collect());
            $totalPoints = 0.0;
            $scorePercentageSum = 0.0;
            $quizAttempts = 0;
            $verifiedSeconds = 0;
            $lastActiveAt = null;
            $topicStats = [];

            foreach ($module->subtopics as $topic) {
                $attempts = $attemptsByTopic->get($topic->id);
                $study = $studyTimeByTopic->get($topic->id);
                $attemptCount = (int) ($attempts?->quiz_attempts ?? 0);
                $studySeconds = (int) ($study?->active_seconds ?? 0);
                $topicVerifiedSeconds = $attemptCount > 0
                    ? min($studySeconds, StudySession::TOPIC_STUDY_CAP_SECONDS)
                    : 0;
                $bestScore = $attempts === null ? null : round((float) $attempts->best_score, 2);
                $completed = $topicVerifiedSeconds >= 300 && $bestScore !== null && $bestScore >= 75;
                $topicLastActiveAt = collect([
                    $attempts?->last_quiz_at,
                    $study?->last_session_at,
                ])->filter()->max();
                $topicLastActiveAt = $topicLastActiveAt === null
                    ? null
                    : CarbonImmutable::parse($topicLastActiveAt)->toIso8601String();

                $topicStats[$topic->id] = [
                    'id' => $topic->id,
                    'title' => $topic->title,
                    'points' => round((float) ($attempts?->total_points ?? 0), 2),
                    'score_percentage_sum' => (float) ($attempts?->score_percentage_sum ?? 0),
                    'best_score' => $bestScore,
                    'quiz_attempts' => $attemptCount,
                    'study_seconds' => min($studySeconds, StudySession::TOPIC_STUDY_CAP_SECONDS),
                    'verified_seconds' => $topicVerifiedSeconds,
                    'completed' => $completed,
                    'status' => $completed
                        ? 'Completed'
                        : ($studySeconds > 0 || $attemptCount > 0 ? 'In Progress' : 'Not Started'),
                    'last_active_at' => $topicLastActiveAt,
                ];

                $totalPoints += (float) ($attempts?->total_points ?? 0);
                $scorePercentageSum += (float) ($attempts?->score_percentage_sum ?? 0);
                $quizAttempts += $attemptCount;
                $verifiedSeconds += $topicVerifiedSeconds;
                if ($topicLastActiveAt !== null && ($lastActiveAt === null || $topicLastActiveAt > $lastActiveAt)) {
                    $lastActiveAt = $topicLastActiveAt;
                }
            }

            $completedTopics = collect($topicStats)->where('completed', true)->count();
            $isInactive = $lastActiveAt === null
                || CarbonImmutable::parse($lastActiveAt)->lt(now()->subDays(14));

            return [
                'id' => $student->id,
                'name' => $student->name,
                'average_score' => $quizAttempts > 0 ? round($scorePercentageSum / $quizAttempts, 2) : null,
                'total_points' => round($totalPoints, 2),
                'quiz_attempts' => $quizAttempts,
                'verified_seconds' => $verifiedSeconds,
                'topics_completed' => $completedTopics,
                'topic_count' => count($topicStats),
                'last_active_at' => $lastActiveAt,
                'status' => $isInactive
                    ? 'Inactive'
                    : ($completedTopics < count($topicStats) ? 'Needs Review' : 'On Track'),
                'topic_stats' => $topicStats,
                'activity_url' => route('super-admin.modules.students.activity', [
                    'module' => $module,
                    'student' => $student,
                ]),
                'overview_url' => route('super-admin.modules.students.overview', [
                    'module' => $module,
                    'student' => $student,
                ]),
                'notice_url' => route('super-admin.modules.students.notifications.store', [
                    'module' => $module,
                    'student' => $student,
                ]),
            ];
        });

        $leaderboard = $studentRows
            ->sort(fn (array $first, array $second): int => ($second['total_points'] <=> $first['total_points'])
                ?: strcasecmp($first['name'], $second['name']))
            ->values()
            ->map(fn (array $student, int $index): array => $student + ['rank' => $index + 1]);
        $reviewStudents = $studentRows
            ->sort(fn (array $first, array $second): int => ($second['verified_seconds'] <=> $first['verified_seconds'])
                ?: strcasecmp($first['name'], $second['name']))
            ->values()
            ->map(fn (array $student, int $index): array => $student + ['rank' => $index + 1]);

        return view('super-admin.modules.show', compact('module', 'students', 'leaderboard', 'reviewStudents'));
    }

    public function adminFlagSubtopic(Request $request, Subtopic $subtopic): RedirectResponse
    {
        $validated = $request->validate([
            'needs_revision' => ['required', 'boolean'],
        ]);

        $subtopic->loadMissing('module.creator');
        $needsRevision = (bool) $validated['needs_revision'];
        $subtopic->update(['needs_revision' => $needsRevision]);

        if ($needsRevision) {
            $recipient = $subtopic->creator
                ?? $subtopic->module?->creator;

            if ($recipient === null) {
                $recipient = User::query()
                    ->where('role', 'admin')
                    ->where('department_id', $subtopic->module?->department_id)
                    ->where(function ($query) use ($subtopic): void {
                        $query->where('course_id', $subtopic->module?->course_id)
                            ->orWhereHas('handledCourses', fn ($courseQuery) => $courseQuery
                                ->where('courses.id', $subtopic->module?->course_id));
                    })
                    ->orderBy('name')
                    ->first();
            }

            if ($recipient !== null) {
                $recipient->notify(new SubtopicNeedsRevisionNotification($subtopic, $request->user()));
            }
        }

        return back()->with(
            'success',
            $needsRevision
                ? 'Topic flagged for revision. The responsible faculty has been notified.'
                : 'Topic revision flag removed.',
        );
    }

    public function index(Request $request): View
    {
        $faculty = $request->user();
        $departmentId = $faculty->department_id;
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'major_id' => ['nullable', 'integer'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
            'academic_term_id' => ['nullable', 'regex:/^(legacy|[1-9][0-9]*)$/'],
            'archive' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,archived,all'],
        ]);
        $courses = Course::query()
            ->where('department_id', $departmentId)
            ->whereIn('id', $faculty->managedCourseIds())
            ->with('majors:id,course_id,name')
            ->orderBy('name')
            ->get();
        $programOptions = [];
        foreach ($courses as $course) {
            if ($course->majors->isEmpty()) {
                $programOptions[] = [
                    'value' => (string) $course->id,
                    'label' => $course->name,
                    'course_id' => $course->id,
                    'major_id' => null,
                    'scope' => 'program',
                ];

                continue;
            }

            foreach ($course->majors as $major) {
                $programOptions[] = [
                    'value' => $course->id.':'.$major->id,
                    'label' => $course->name.' — '.$major->name,
                    'course_id' => $course->id,
                    'major_id' => $major->id,
                    'scope' => 'major',
                ];
            }

            $programOptions[] = [
                'value' => $course->id.':shared',
                'label' => $course->name.' — Shared across majors',
                'course_id' => $course->id,
                'major_id' => null,
                'scope' => 'shared',
            ];
            $programOptions[] = [
                'value' => $course->id.':all',
                'label' => $course->name.' — All majors',
                'course_id' => $course->id,
                'major_id' => null,
                'scope' => 'all',
            ];
        }

        $selectedCourseId = null;
        $selectedMajorId = null;
        $selectedProgramScope = null;
        $selectedScopeKind = 'all';
        if (isset($validated['program_scope'])) {
            $selectedOption = collect($programOptions)->firstWhere('value', $validated['program_scope']);
            abort_if($selectedOption === null, 404);
            $selectedCourseId = $selectedOption['course_id'];
            $selectedMajorId = $selectedOption['major_id'];
            $selectedProgramScope = $selectedOption['value'];
            $selectedScopeKind = $selectedOption['scope'];
        } elseif (isset($validated['course_id'])) {
            $selectedCourseId = (int) $validated['course_id'];
            $selectedCourse = $courses->firstWhere('id', $selectedCourseId);
            abort_if($selectedCourse === null, 404);
            if (isset($validated['major_id'])) {
                $selectedMajorId = $selectedCourse->majors()
                    ->whereKey($validated['major_id'])
                    ->firstOrFail()
                    ->id;
                $selectedProgramScope = $selectedCourseId.':'.$selectedMajorId;
                $selectedScopeKind = 'major';
            } elseif ($selectedCourse->majors->isEmpty()) {
                $selectedProgramScope = (string) $selectedCourseId;
                $selectedScopeKind = 'program';
            } else {
                $selectedProgramScope = $selectedCourseId.':all';
                $selectedScopeKind = 'all';
            }
        } elseif ($courses->count() === 1 && $courses->first()->majors->isEmpty()) {
            $selectedCourseId = $courses->first()->id;
            $selectedProgramScope = (string) $selectedCourseId;
            $selectedScopeKind = 'program';
        }
        $selectedProgramLabel = collect($programOptions)
            ->firstWhere('value', $selectedProgramScope)['label'] ?? null;
        $availableTerms = AcademicTerm::query()
            ->where('department_id', $departmentId)
            ->whereHas('courses', fn ($query) => $query->whereIn(
                'courses.id',
                $selectedCourseId === null ? $courses->modelKeys() : [$selectedCourseId],
            ))
            ->whereIn('status', [AcademicTerm::STATUS_ACTIVE, AcademicTerm::STATUS_ARCHIVED])
            ->orderByDesc('academic_year')
            ->get();
        $requestedAcademicTermId = $validated['academic_term_id'] ?? null;
        $requestedAcademicTerm = is_numeric($requestedAcademicTermId)
            ? $availableTerms->firstWhere('id', (int) $requestedAcademicTermId)
            : null;
        $archiveView = $requestedAcademicTermId !== 'legacy'
            && ($request->boolean('archive')
                || $requestedAcademicTerm?->status === AcademicTerm::STATUS_ARCHIVED);
        $activeAcademicTerm = $availableTerms->firstWhere('status', AcademicTerm::STATUS_ACTIVE);
        $archivedTerms = $availableTerms
            ->where('status', AcademicTerm::STATUS_ARCHIVED)
            ->take(1)
            ->values();
        $terms = $archiveView
            ? collect([$activeAcademicTerm, $archivedTerms->first()])
                ->filter()
                ->unique('id')
                ->values()
            : collect([$activeAcademicTerm])
                ->filter()
                ->values();
        $showLegacyModules = ! $archiveView && (
            $requestedAcademicTermId === 'legacy'
            || ($requestedAcademicTermId === null && $terms->isEmpty())
        );
        $selectedAcademicTermId = $showLegacyModules
            ? null
            : ($requestedAcademicTermId !== null ? (int) $requestedAcademicTermId : (
                $archiveView ? null : $terms->first()?->id
            ));
        if ($requestedAcademicTermId !== null && ! $showLegacyModules
            && ! $terms->contains('id', $selectedAcademicTermId)) {
            abort(404);
        }
        $includeLegacyModulesWithLatestTerm = ! $archiveView
            && ! $showLegacyModules
            && $selectedAcademicTermId !== null
            && $selectedAcademicTermId === $terms->firstWhere('status', AcademicTerm::STATUS_ACTIVE)?->id;
        $activeTerm = $this->activeTermForDepartment((int) $departmentId);
        $selectedAcademicTerm = $terms->firstWhere('id', $selectedAcademicTermId);
        $moduleStatus = $archiveView
            ? ($selectedAcademicTerm?->status === AcademicTerm::STATUS_ACTIVE ? 'archived' : 'all')
            : ($validated['status'] ?? 'active');
        $termSetupExists = AcademicTerm::query()->where('department_id', $departmentId)->exists();
        $activeCourseOfferings = $activeTerm === null
            ? collect()
            : $activeTerm->activeCourses()
                ->whereIn('courses.id', $courses->modelKeys())
                ->get(['courses.id'])
                ->keyBy('id');
        $copyAvailableCourseIds = $activeCourseOfferings->keys()
            ->map(static fn (int|string $courseId): int => (int) $courseId)
            ->all();
        $majorOfferingsByCourse = $activeTerm === null
            ? collect()
            : DB::table('academic_term_course_majors')
                ->where('academic_term_id', $activeTerm->id)
                ->whereIn('course_id', $copyAvailableCourseIds)
                ->get(['course_id', 'major_id', 'ended_at'])
                ->groupBy('course_id')
                ->map(fn ($majorOfferings) => $majorOfferings->keyBy('major_id'));
        $copyAvailableMajorIds = [];
        foreach ($courses as $course) {
            $activeCourseOffering = $activeCourseOfferings->get($course->id);
            if ($activeCourseOffering === null) {
                continue;
            }

            $majorOfferings = $majorOfferingsByCourse->get($course->id, collect());
            foreach ($course->majors as $major) {
                $majorOffering = $majorOfferings->firstWhere('major_id', $major->id);
                $isMajorActive = $majorOffering !== null
                    ? $majorOffering->ended_at === null
                    : ! $activeCourseOffering->pivot->majors_restricted;
                if ($isMajorActive) {
                    $copyAvailableMajorIds[] = (int) $major->id;
                }
            }
        }

        $modules = Module::query()
            ->with([
                'course:id,name',
                'academicTerm:id,academic_year',
                'major:id,name',
            ])
            ->withCount('subtopics')
            ->forFaculty($faculty)
            ->when($showLegacyModules, fn ($query) => $query->whereNull('academic_term_id'))
            ->when($archiveView && $selectedAcademicTermId === null, fn ($query) => $query->whereIn(
                'academic_term_id',
                [],
            ))
            ->when(! $showLegacyModules && $selectedAcademicTermId !== null, function ($query) use (
                $selectedAcademicTermId,
                $includeLegacyModulesWithLatestTerm,
            ): void {
                $query->where(function ($termQuery) use (
                    $selectedAcademicTermId,
                    $includeLegacyModulesWithLatestTerm,
                ): void {
                    $termQuery->where('academic_term_id', $selectedAcademicTermId);
                    if ($includeLegacyModulesWithLatestTerm) {
                        $termQuery->orWhereNull('academic_term_id');
                    }
                });
            })
            ->when($moduleStatus === 'archived', fn ($query) => $query->whereNotNull('archived_at'))
            ->when($moduleStatus === 'active', function ($query) use ($selectedAcademicTermId, $activeTerm): void {
                $query->whereNull('archived_at');
                if ($selectedAcademicTermId === null) {
                    $query->where(function ($termQuery) use ($activeTerm): void {
                        $termQuery->whereNull('academic_term_id');
                        if ($activeTerm !== null) {
                            $termQuery->orWhere('academic_term_id', $activeTerm->id);
                        }
                    });
                }
            })
            ->when($selectedCourseId !== null, fn ($query) => $query->where('course_id', $selectedCourseId))
            ->when(in_array($selectedScopeKind, ['program', 'shared'], true), fn ($query) => $query->whereNull('major_id'))
            ->when($selectedScopeKind === 'major', fn ($query) => $query->where(function ($majorQuery) use ($selectedMajorId): void {
                $majorQuery->whereNull('major_id')
                    ->orWhere('major_id', $selectedMajorId);
            }))
            ->latest()
            ->get();

        return view('admin.modules.index', compact(
            'modules',
            'courses',
            'programOptions',
            'selectedCourseId',
            'selectedMajorId',
            'selectedProgramScope',
            'selectedScopeKind',
            'selectedProgramLabel',
            'terms',
            'selectedAcademicTermId',
            'selectedAcademicTerm',
            'showLegacyModules',
            'archiveView',
            'moduleStatus',
            'copyAvailableCourseIds',
            'copyAvailableMajorIds',
            'activeTerm',
            'termSetupExists',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $admin = $request->user();
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120', // Validate image upload up to 5MB
            'course_id' => ['required_without:program_scope', 'nullable', 'integer', 'exists:courses,id'],
            'major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
        ]);
        $programScope = $validated['program_scope'] ?? null;
        $majorId = null;
        if ($programScope !== null) {
            [$scopeCourseId, $scope] = array_pad(explode(':', $programScope, 2), 2, null);
            $course = Course::query()
                ->whereKey((int) $scopeCourseId)
                ->where('department_id', $admin->department_id)
                ->with('majors:id,course_id')
                ->firstOrFail();

            if ($scope === 'all') {
                throw ValidationException::withMessages([
                    'program_scope' => 'Choose a specific major or shared program scope to create a module.',
                ]);
            }
            if ($scope === 'shared' && $course->majors->isEmpty()) {
                abort(404);
            }
            if ($scope === null && $course->majors->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'program_scope' => 'Choose a major or shared program scope for this program.',
                ]);
            }
            if ($scope !== null && $scope !== 'shared') {
                $majorId = $course->majors()->whereKey((int) $scope)->firstOrFail()->id;
            }
        } else {
            $course = Course::query()
                ->whereKey($validated['course_id'])
                ->where('department_id', $admin->department_id)
                ->firstOrFail();
            if (isset($validated['major_id'])) {
                $majorId = $course->majors()->whereKey($validated['major_id'])->firstOrFail()->id;
            }
        }
        abort_unless($admin->managesCourse($course->id), 404);
        $activeTerm = $this->activeTermForDepartment((int) $admin->department_id);
        $termSetupExists = AcademicTerm::query()->where('department_id', $admin->department_id)->exists();
        if ($activeTerm === null && $termSetupExists) {
            throw ValidationException::withMessages([
                'academic_term' => 'Create and activate an academic term before adding modules.',
            ]);
        }
        if ($activeTerm !== null && ! $activeTerm->activeCourses()->where('courses.id', $course->id)->exists()) {
            throw ValidationException::withMessages([
                'course_id' => 'This program is not offered in the active academic term.',
            ]);
        }

        $logoPath = null;
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('modules/logos', 'public');
        }

        Module::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'logo_path' => $logoPath,
            'department_id' => $admin->department_id,
            'course_id' => $course->id,
            'major_id' => $majorId,
            'academic_term_id' => $activeTerm?->id,
            'created_by' => $admin->id,
        ]);

        return redirect()
            ->route('admin.modules.index', $programScope === null
                ? ['course_id' => $course->id]
                : ['program_scope' => $programScope])
            ->with('success', 'Module created successfully.');
    }

    public function edit(Module $module): View
    {
        $this->ensureModuleCanBeEdited($module);

        return view('admin.modules.edit', compact('module'));
    }

    public function update(Request $request, Module $module): RedirectResponse
    {
        $this->ensureModuleCanBeEdited($module);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
        ]);

        $newLogoPath = $request->hasFile('logo')
            ? $request->file('logo')->store('modules/logos', 'public')
            : null;
        $previousLogoPath = $module->logo_path;
        $activeTerm = $module->academic_term_id === null
            ? $this->activeTermForDepartment((int) $module->department_id)
            : null;
        $termSetupExists = AcademicTerm::query()->where('department_id', $module->department_id)->exists();
        if ($module->academic_term_id === null && $activeTerm === null && $termSetupExists) {
            throw ValidationException::withMessages([
                'academic_term' => 'Activate an academic term before assigning this legacy module.',
            ]);
        }
        if ($module->academic_term_id === null && $activeTerm !== null
            && ! $activeTerm->activeCourses()->where('courses.id', $module->course_id)->exists()) {
            throw ValidationException::withMessages([
                'academic_term' => 'The module’s program is not offered in the active academic term.',
            ]);
        }

        DB::transaction(function () use ($module, $validated, $newLogoPath, $previousLogoPath, $activeTerm): void {
            $module->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'logo_path' => $newLogoPath ?? $previousLogoPath,
                'academic_term_id' => $module->academic_term_id ?? $activeTerm?->id,
            ]);

            if ($module->academic_term_id !== null) {
                $module->subtopics()->whereNull('academic_term_id')->update([
                    'academic_term_id' => $module->academic_term_id,
                ]);
            }
        });

        if ($newLogoPath !== null && $previousLogoPath !== null) {
            Storage::disk('public')->delete($previousLogoPath);
        }

        return redirect()->route('admin.modules.show', $module)
            ->with('success', 'Module updated successfully.');
    }

    public function archive(Module $module): RedirectResponse
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        if ($module->archived_at === null) {
            $module->update([
                'archived_at' => now(),
                'archived_by' => auth()->id(),
            ]);
        }

        return redirect()->route('admin.modules.index')
            ->with('success', 'Module archived. Its learning and assessment history has been preserved.');
    }

    public function restore(Module $module): RedirectResponse
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        $result = DB::transaction(function () use ($module): array {
            $archivedModule = Module::query()->lockForUpdate()->findOrFail($module->id);
            $activeTerm = $this->activeTermForDepartment((int) $archivedModule->department_id);

            abort_unless(
                $archivedModule->archived_at !== null
                    && $activeTerm !== null
                    && $archivedModule->academic_term_id === $activeTerm->id,
                404,
            );
            abort_unless(
                $activeTerm->activeCourses()->where('courses.id', $archivedModule->course_id)->exists()
                    && $activeTerm->offersMajorForCourse(
                        (int) $archivedModule->course_id,
                        $archivedModule->major_id === null ? null : (int) $archivedModule->major_id,
                    ),
                404,
            );

            $activeCopies = Module::query()
                ->where('copied_from_module_id', $archivedModule->id)
                ->where('academic_term_id', $activeTerm->id)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->get();
            $isLegacyCopy = false;

            if ($activeCopies->isEmpty()) {
                $legacyCopies = $this->findMatchingLegacyCopies($archivedModule, $activeTerm);

                if ($legacyCopies->count() > 1) {
                    throw ValidationException::withMessages([
                        'module' => 'Multiple active modules share this program, term, and name. The copy cannot be identified safely.',
                    ]);
                }

                if ($legacyCopies->isNotEmpty()) {
                    $activeCopies = $legacyCopies;
                    $isLegacyCopy = true;
                }
            }

            if ($activeCopies->count() > 1) {
                throw ValidationException::withMessages([
                    'module' => 'Multiple active copies were found. The module cannot be merged automatically.',
                ]);
            }

            if ($activeCopies->isEmpty()) {
                $archivedModule->update([
                    'archived_at' => null,
                    'archived_by' => null,
                ]);

                return ['module' => $archivedModule, 'merged' => false, 'files' => []];
            }

            $activeCopy = $activeCopies->first();
            $filesToDelete = $this->mergeArchivedModuleIntoActiveCopy(
                $archivedModule,
                $activeCopy,
                $isLegacyCopy,
            );

            return ['module' => $activeCopy, 'merged' => true, 'files' => $filesToDelete];
        });

        if ($result['files'] !== [] && ! Storage::disk('public')->delete($result['files'])) {
            throw new RuntimeException('Merged module files could not be cleaned up.');
        }

        $successMessage = $result['merged']
            ? 'Module restored by merging its student history with the existing active copy.'
            : 'Module restored to active modules. Its topics and student history are unchanged.';

        return redirect()
            ->route('admin.modules.index', ['course_id' => $result['module']->course_id])
            ->with('success', $successMessage);
    }

    public function copy(Module $module): RedirectResponse
    {
        $faculty = auth()->user();
        abort_unless($faculty->role === 'admin', 404);
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        $activeTerm = $this->activeTermForDepartment((int) $module->department_id);
        if ($activeTerm === null) {
            throw ValidationException::withMessages([
                'academic_term' => 'Activate an academic term before copying a module.',
            ]);
        }

        abort_if(
            $module->academic_term_id === $activeTerm->id && $module->archived_at === null,
            404,
        );
        abort_unless(
            $activeTerm->activeCourses()->where('courses.id', $module->course_id)->exists(),
            404,
        );
        if ($module->major_id !== null) {
            abort_unless(
                $activeTerm->offersMajorForCourse((int) $module->course_id, (int) $module->major_id),
                404,
            );
        }

        $module->load('subtopics');
        $publicDisk = Storage::disk('public');
        $copiedFilePaths = [];
        $copyStoredFile = function (?string $sourcePath, string $directory) use ($publicDisk, &$copiedFilePaths): ?string {
            if ($sourcePath === null) {
                return null;
            }

            if (! $publicDisk->exists($sourcePath)) {
                throw ValidationException::withMessages([
                    'module' => 'A module or reviewer file is missing. Nothing was copied.',
                ]);
            }

            $destinationPath = $directory.'/'.Str::uuid().'-'.basename($sourcePath);
            $copiedFilePaths[] = $destinationPath;
            if (! $publicDisk->copy($sourcePath, $destinationPath)) {
                throw ValidationException::withMessages([
                    'module' => 'A module or reviewer file could not be copied. Nothing was copied.',
                ]);
            }

            return $destinationPath;
        };

        try {
            $logoPath = $copyStoredFile($module->logo_path, 'modules/logos/copies');
            $copiedSubtopics = $module->subtopics->map(function (Subtopic $subtopic) use ($copyStoredFile): array {
                return [
                    'source' => $subtopic,
                    'file_path' => $copyStoredFile($subtopic->file_path, 'modules/subtopics/copies'),
                ];
            });

            DB::transaction(function () use ($module, $faculty, $activeTerm, $logoPath, $copiedSubtopics): void {
                $targetTerm = AcademicTerm::query()
                    ->whereKey($activeTerm->id)
                    ->where('department_id', $module->department_id)
                    ->where('status', AcademicTerm::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (! $targetTerm->activeCourses()->where('courses.id', $module->course_id)->exists()) {
                    throw ValidationException::withMessages([
                        'academic_term' => 'The module’s program is no longer offered in the active academic term.',
                    ]);
                }
                if ($module->major_id !== null
                    && ! $targetTerm->offersMajorForCourse((int) $module->course_id, (int) $module->major_id)) {
                    throw ValidationException::withMessages([
                        'academic_term' => 'The module’s major is no longer offered in the active academic term.',
                    ]);
                }

                $newModule = Module::create([
                    'title' => $module->title,
                    'description' => $module->description,
                    'logo_path' => $logoPath,
                    'department_id' => $module->department_id,
                    'course_id' => $module->course_id,
                    'major_id' => $module->major_id,
                    'academic_term_id' => $targetTerm->id,
                    'copied_from_module_id' => $module->id,
                    'created_by' => $faculty->id,
                ]);

                foreach ($copiedSubtopics as $copiedSubtopic) {
                    /** @var Subtopic $sourceSubtopic */
                    $sourceSubtopic = $copiedSubtopic['source'];
                    $newModule->subtopics()->create([
                        'academic_term_id' => $targetTerm->id,
                        'copied_from_subtopic_id' => $sourceSubtopic->id,
                        'title' => $sourceSubtopic->title,
                        'description' => $sourceSubtopic->description,
                        'file_path' => $copiedSubtopic['file_path'],
                        'extracted_text' => $sourceSubtopic->extracted_text,
                        'text_extraction_status' => $sourceSubtopic->text_extraction_status,
                        'needs_revision' => $sourceSubtopic->needs_revision,
                        'created_by' => $faculty->id,
                    ]);
                }

            });
        } catch (Throwable $exception) {
            if ($copiedFilePaths !== [] && ! $publicDisk->delete($copiedFilePaths)) {
                throw new RuntimeException('Partial module copy files could not be removed.', previous: $exception);
            }

            throw $exception;
        }

        return redirect()->route('admin.modules.index', ['course_id' => $module->course_id])
            ->with('success', 'Module copied into the active academic term without its student history.');
    }

    /**
     * @return array<int, string>
     */
    private function mergeArchivedModuleIntoActiveCopy(
        Module $archivedModule,
        Module $activeCopy,
        bool $isLegacyCopy,
    ): array {
        $sourceSubtopics = $archivedModule->subtopics()->orderBy('id')->lockForUpdate()->get();
        $copiedSubtopics = $activeCopy->subtopics()->orderBy('id')->lockForUpdate()->get();
        if ($isLegacyCopy) {
            $sourceSubtopicsByTitle = $sourceSubtopics->groupBy(
                fn (Subtopic $subtopic): string => mb_strtolower(trim($subtopic->title), 'UTF-8'),
            );
            $copiedSubtopicsByTitle = $copiedSubtopics->groupBy(
                fn (Subtopic $subtopic): string => mb_strtolower(trim($subtopic->title), 'UTF-8'),
            );
            $copiedSubtopics = $sourceSubtopicsByTitle->mapWithKeys(
                function (Collection $sourceTopics, string $title) use ($copiedSubtopicsByTitle): array {
                    $copyTopics = $copiedSubtopicsByTitle->get($title, collect());

                    if ($sourceTopics->count() !== 1 || $copyTopics->count() !== 1) {
                        return [];
                    }

                    return [$sourceTopics->first()->id => $copyTopics->first()];
                },
            );
        } else {
            $copiedSubtopics = $copiedSubtopics
                ->whereIn('copied_from_subtopic_id', $sourceSubtopics->modelKeys())
                ->keyBy('copied_from_subtopic_id');
        }
        $subtopicIdMap = [];
        $filesToDelete = array_filter([$archivedModule->logo_path]);

        foreach ($sourceSubtopics as $sourceSubtopic) {
            $copiedSubtopic = $copiedSubtopics->get($sourceSubtopic->id);

            if ($copiedSubtopic === null) {
                $sourceSubtopic->update([
                    'module_id' => $activeCopy->id,
                    'academic_term_id' => $activeCopy->academic_term_id,
                ]);

                continue;
            }

            $subtopicIdMap[$sourceSubtopic->id] = $copiedSubtopic->id;

            DB::table('tests')
                ->where('subtopic_id', $sourceSubtopic->id)
                ->update(['subtopic_id' => $copiedSubtopic->id]);
            DB::table('study_sessions')
                ->where('subtopic_id', $sourceSubtopic->id)
                ->update(['subtopic_id' => $copiedSubtopic->id]);
            DB::table('question_bank_items')
                ->where('subtopic_id', $sourceSubtopic->id)
                ->update(['subtopic_id' => $copiedSubtopic->id]);
            DB::table('flashcards')
                ->where('subtopic_id', $sourceSubtopic->id)
                ->update(['subtopic_id' => $copiedSubtopic->id]);

            if ($sourceSubtopic->file_path !== null
                && $sourceSubtopic->file_path !== $copiedSubtopic->file_path) {
                $filesToDelete[] = $sourceSubtopic->file_path;
            }

            $copiedSubtopic->update(['copied_from_subtopic_id' => null]);
        }

        DB::table('study_sessions')
            ->where('module_id', $archivedModule->id)
            ->update(['module_id' => $activeCopy->id]);

        $notifications = DB::table('notifications')
            ->where('type', SubtopicNeedsRevisionNotification::class)
            ->where('data->module_id', (string) $archivedModule->id)
            ->get(['id', 'data']);

        foreach ($notifications as $notification) {
            $data = json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR);
            $data['module_id'] = $activeCopy->id;
            if (isset($data['subtopic_id'])) {
                $data['subtopic_id'] = $subtopicIdMap[$data['subtopic_id']] ?? $data['subtopic_id'];
            }
            $data['url'] = route('admin.modules.show', $activeCopy);

            DB::table('notifications')
                ->where('id', $notification->id)
                ->update(['data' => json_encode($data, JSON_THROW_ON_ERROR)]);
        }

        $activeCopy->update(['copied_from_module_id' => null]);
        $archivedModule->delete();

        return array_values(array_unique($filesToDelete));
    }

    private function findMatchingLegacyCopies(Module $archivedModule, AcademicTerm $activeTerm): Collection
    {
        return Module::query()
            ->where('department_id', $archivedModule->department_id)
            ->where('course_id', $archivedModule->course_id)
            ->where('major_id', $archivedModule->major_id)
            ->where('academic_term_id', $activeTerm->id)
            ->whereNull('archived_at')
            ->whereNull('copied_from_module_id')
            ->where('title', $archivedModule->title)
            ->where('created_at', '>=', $archivedModule->archived_at)
            ->lockForUpdate()
            ->get();
    }

    public function show(Module $module): View
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        $module->load('subtopics:id,module_id,title');
        $subtopicIds = $module->subtopics->modelKeys();
        $students = $module->course_id === null
            ? collect()
            : User::query()
                ->where('role', 'student')
                ->where('department_id', $module->department_id)
                ->where('course_id', $module->course_id)
                ->when($module->academic_term_id !== null, fn ($query) => $query
                    ->whereHas('studentEnrollments', function (Builder $enrollmentQuery) use ($module): void {
                        $enrollmentQuery->where('academic_term_id', $module->academic_term_id);

                        if ($module->major_id !== null) {
                            $enrollmentQuery->where('major_id', $module->major_id);
                        }
                    }))
                ->when($module->academic_term_id === null && $module->major_id !== null, fn ($query) => $query
                    ->where('major_id', $module->major_id))
                ->orderBy('name')
                ->get(['id', 'name']);
        $attemptStatsByStudentTopic = collect();
        $studyTimeStatsByStudentTopic = collect();

        if ($students->isNotEmpty() && $subtopicIds !== []) {
            $attemptStatsByStudentTopic = Result::query()
                ->join('tests', 'tests.id', '=', 'results.test_id')
                ->whereIn('results.user_id', $students->modelKeys())
                ->whereIn('tests.subtopic_id', $subtopicIds)
                ->where('tests.department_id', $module->department_id)
                ->where('tests.course_id', $module->course_id)
                ->where('tests.is_general', false)
                ->when($module->academic_term_id !== null, fn ($query) => $query
                    ->where('tests.academic_term_id', $module->academic_term_id))
                ->where('results.total_questions', '>', 0)
                ->selectRaw('results.user_id, tests.subtopic_id')
                ->selectRaw('SUM(ROUND(results.score * 50.0 / results.total_questions, 2)) as total_points')
                ->selectRaw('SUM(results.score * 100.0 / results.total_questions) as score_percentage_sum')
                ->selectRaw('MAX(results.score * 100.0 / results.total_questions) as best_score')
                ->selectRaw('COUNT(*) as quiz_attempts')
                ->selectRaw('MAX(results.created_at) as last_quiz_at')
                ->groupBy('results.user_id', 'tests.subtopic_id')
                ->get()
                ->groupBy('user_id')
                ->map(fn (Collection $topicStats): Collection => $topicStats->keyBy('subtopic_id'));

            $studyTimeStatsByStudentTopic = StudySession::query()
                ->where('module_id', $module->id)
                ->whereIn('user_id', $students->modelKeys())
                ->whereIn('subtopic_id', $subtopicIds)
                ->when($module->academic_term_id !== null, fn ($query) => $query
                    ->where('academic_term_id', $module->academic_term_id))
                ->selectRaw('user_id, subtopic_id, SUM(active_seconds) as active_seconds')
                ->selectRaw('MAX(last_heartbeat_at) as last_session_at')
                ->groupBy('user_id', 'subtopic_id')
                ->get()
                ->groupBy('user_id')
                ->map(fn (Collection $topicStats): Collection => $topicStats->keyBy('subtopic_id'));
        }

        $studentRows = $students->map(function (User $student) use (
            $attemptStatsByStudentTopic,
            $studyTimeStatsByStudentTopic,
            $module,
        ): array {
            $attemptsByTopic = $attemptStatsByStudentTopic->get($student->id, collect());
            $studyTimeByTopic = $studyTimeStatsByStudentTopic->get($student->id, collect());
            $totalPoints = 0.0;
            $scorePercentageSum = 0.0;
            $quizAttempts = 0;
            $verifiedSeconds = 0;
            $lastActiveAt = null;
            $topicStats = [];

            foreach ($module->subtopics as $topic) {
                $attempts = $attemptsByTopic->get($topic->id);
                $study = $studyTimeByTopic->get($topic->id);
                $attemptCount = (int) ($attempts?->quiz_attempts ?? 0);
                $studySeconds = (int) ($study?->active_seconds ?? 0);
                $topicVerifiedSeconds = $attemptCount > 0
                    ? min($studySeconds, StudySession::TOPIC_STUDY_CAP_SECONDS)
                    : 0;
                $bestScore = $attempts === null ? null : round((float) $attempts->best_score, 2);
                $completed = $topicVerifiedSeconds >= 300 && $bestScore !== null && $bestScore >= 75;
                $topicLastActiveAt = collect([
                    $attempts?->last_quiz_at,
                    $study?->last_session_at,
                ])->filter()->max();
                $topicLastActiveAt = $topicLastActiveAt === null
                    ? null
                    : CarbonImmutable::parse($topicLastActiveAt)->toIso8601String();

                $topicStats[$topic->id] = [
                    'id' => $topic->id,
                    'title' => $topic->title,
                    'points' => round((float) ($attempts?->total_points ?? 0), 2),
                    'score_percentage_sum' => (float) ($attempts?->score_percentage_sum ?? 0),
                    'best_score' => $bestScore,
                    'quiz_attempts' => $attemptCount,
                    'study_seconds' => min($studySeconds, StudySession::TOPIC_STUDY_CAP_SECONDS),
                    'verified_seconds' => $topicVerifiedSeconds,
                    'completed' => $completed,
                    'status' => $completed
                        ? 'Completed'
                        : ($studySeconds > 0 || $attemptCount > 0 ? 'In Progress' : 'Not Started'),
                    'last_active_at' => $topicLastActiveAt,
                ];

                $totalPoints += (float) ($attempts?->total_points ?? 0);
                $scorePercentageSum += (float) ($attempts?->score_percentage_sum ?? 0);
                $quizAttempts += $attemptCount;
                $verifiedSeconds += $topicVerifiedSeconds;
                if ($topicLastActiveAt !== null && ($lastActiveAt === null || $topicLastActiveAt > $lastActiveAt)) {
                    $lastActiveAt = $topicLastActiveAt;
                }
            }

            $completedTopics = collect($topicStats)->where('completed', true)->count();
            $isInactive = $lastActiveAt === null
                || CarbonImmutable::parse($lastActiveAt)->lt(now()->subDays(14));

            return [
                'id' => $student->id,
                'name' => $student->name,
                'average_score' => $quizAttempts > 0 ? round($scorePercentageSum / $quizAttempts, 2) : null,
                'score_percentage_sum' => $scorePercentageSum,
                'total_points' => round($totalPoints, 2),
                'quiz_attempts' => $quizAttempts,
                'verified_seconds' => $verifiedSeconds,
                'topics_completed' => $completedTopics,
                'topic_count' => count($topicStats),
                'last_active_at' => $lastActiveAt,
                'status' => $isInactive
                    ? 'Inactive'
                    : ($completedTopics < count($topicStats) ? 'Needs Review' : 'On Track'),
                'topic_stats' => $topicStats,
                'activity_url' => route('admin.modules.students.activity', [
                    'module' => $module,
                    'student' => $student,
                ]),
                'overview_url' => route('admin.modules.students.overview', [
                    'module' => $module,
                    'student' => $student,
                ]),
                'notice_url' => route('admin.modules.students.notifications.store', [
                    'module' => $module,
                    'student' => $student,
                ]),
            ];
        });

        $leaderboard = $studentRows
            ->sort(fn (array $first, array $second): int => ($second['total_points'] <=> $first['total_points'])
                ?: strcasecmp($first['name'], $second['name']))
            ->values()
            ->map(fn (array $student, int $index): array => $student + ['rank' => $index + 1]);
        $reviewStudents = $studentRows
            ->sort(fn (array $first, array $second): int => ($second['verified_seconds'] <=> $first['verified_seconds'])
                ?: strcasecmp($first['name'], $second['name']))
            ->values()
            ->map(fn (array $student, int $index): array => $student + ['rank' => $index + 1]);

        return view('admin.modules.show', compact('module', 'leaderboard', 'reviewStudents'));
    }

    public function sendStudentNotice(Request $request, Module $module, User $student): RedirectResponse
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);
        $this->ensureStudentIsEnrolledInModule($student, $module);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        StudentNotification::create([
            'subject' => $module->title,
            'message' => $validated['message'],
            'student_id' => $student->id,
            'admin_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Notice sent to '.$student->name.'.');
    }

    private function ensureStudentIsEnrolledInModule(User $student, Module $module): void
    {
        $enrollment = $module->academic_term_id === null
            ? null
            : $student->studentEnrollments()
                ->where('academic_term_id', $module->academic_term_id)
                ->where('course_id', $module->course_id)
                ->first();
        $studentMajorId = $enrollment === null ? $student->major_id : $enrollment->major_id;

        abort_unless(
            $student->role === 'student'
                && $student->department_id === $module->department_id
                && $module->course_id !== null
                && $student->course_id === $module->course_id
                && ($module->academic_term_id === null || $enrollment !== null)
                && ($module->major_id === null || $module->major_id === $studentMajorId),
            404,
        );
    }

    public function destroy(Module $module): RedirectResponse
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        $module->load('subtopics:id,module_id,file_path');
        $filePaths = $module->subtopics->pluck('file_path')->filter()->all();
        if ($module->logo_path !== null) {
            $filePaths[] = $module->logo_path;
        }

        DB::transaction(function () use ($module): void {
            $lockedModule = Module::query()->whereKey($module->id)->lockForUpdate()->firstOrFail();
            $lockedModule->subtopics()->delete();
            $lockedModule->delete();
        });

        foreach ($filePaths as $filePath) {
            Storage::disk('public')->delete($filePath);
        }

        return redirect()->route('admin.modules.index')
            ->with('success', 'Module deleted successfully.');
    }

    public function storeSubtopic(Request $request, Module $module)
    {
        $this->ensureModuleCanBeModified($module);
        if ($module->academic_term_id === null
            && AcademicTerm::query()->where('department_id', $module->department_id)->exists()
            && $this->activeTermForDepartment((int) $module->department_id) !== null) {
            throw ValidationException::withMessages([
                'academic_term' => 'Assign this legacy module to the active term before adding new topics.',
            ]);
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'file' => 'required|file|mimes:pdf,doc,docx,ppt,pptx,zip|max:76800',
        ]);

        $filePath = $request->file('file')->store('modules/subtopics', 'public');

        $subtopic = $module->subtopics()->create([
            'title' => $request->title,
            'file_path' => $filePath,
            'created_by' => $request->user()->id,
            'academic_term_id' => $module->academic_term_id,
            'needs_revision' => false,
            'text_extraction_status' => $this->isPdf($filePath)
                ? Subtopic::TEXT_EXTRACTION_PENDING
                : Subtopic::TEXT_EXTRACTION_NOT_REQUIRED,
        ]);

        if ($this->isPdf($filePath)) {
            ProcessMathPdfJob::dispatch($subtopic->id, $filePath);
        }

        return redirect()->route('admin.modules.show', $module)->with('success', 'Topic added successfully.');
    }

    public function destroySubtopic(Subtopic $subtopic)
    {
        $this->ensureModuleCanBeModified($subtopic->module);
        $filePath = $subtopic->file_path;

        DB::transaction(function () use ($subtopic): void {
            $lockedSubtopic = Subtopic::query()
                ->whereKey($subtopic->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSubtopic->tests()->exists()
                || $lockedSubtopic->studySessions()->exists()
                || $lockedSubtopic->questionBankItems()->exists()) {
                throw ValidationException::withMessages([
                    'subtopic' => 'This topic has assessment, study, or question-bank history. Archive its module to preserve those records.',
                ]);
            }

            $lockedSubtopic->delete();
        });

        if ($filePath !== null) {
            Storage::disk('public')->delete($filePath);
        }

        return redirect()->back()->with('success', 'Topic deleted successfully.');
    }

    /**
     * Update the specified subtopic and handle optional file replacement.
     */
    public function updateSubtopic(Request $request, Subtopic $subtopic)
    {
        $this->ensureModuleCanBeModified($subtopic->module);

        $request->validate([
            'title' => 'required|string|max:255',
            'file' => 'nullable|file|mimes:pdf,doc,docx,ppt,pptx,zip|max:76800',
        ]);

        $subtopic->title = $request->title;
        $subtopic->needs_revision = false;
        $oldFilePath = $subtopic->file_path;
        $newFilePath = null;

        // If a new file is uploaded, replace the old one
        if ($request->hasFile('file')) {
            $newFilePath = $request->file('file')->store('modules/subtopics', 'public');
            $subtopic->file_path = $newFilePath;
            $subtopic->extracted_text = null;
            $subtopic->text_extraction_status = $this->isPdf($newFilePath)
                ? Subtopic::TEXT_EXTRACTION_PENDING
                : Subtopic::TEXT_EXTRACTION_NOT_REQUIRED;
        }

        $subtopic->save();

        if ($newFilePath !== null) {
            if ($oldFilePath && Storage::disk('public')->exists($oldFilePath)) {
                Storage::disk('public')->delete($oldFilePath);
            }

            if ($this->isPdf($newFilePath)) {
                ProcessMathPdfJob::dispatch($subtopic->id, $newFilePath);
            }
        }

        return redirect()->back()->with('success', 'Topic updated successfully.');
    }

    private function isPdf(string $filePath): bool
    {
        return strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'pdf';
    }

    private function ensureModuleBelongsToAuthenticatedAdmin(Module $module): void
    {
        $user = auth()->user();

        abort_unless(
            $user->role === 'super-admin'
                || ($user->role === 'admin'
                    && $module->department_id === $user->department_id
                    && $module->course_id !== null
                    && $user->managesCourse((int) $module->course_id)),
            404,
        );
    }

    private function ensureModuleCanBeModified(Module $module): void
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);
        abort_unless($module->archived_at === null, 404);

        $this->ensureModuleBelongsToActiveTerm($module);
    }

    private function ensureModuleCanBeEdited(Module $module): void
    {
        $this->ensureModuleBelongsToAuthenticatedAdmin($module);

        if ($module->academic_term_id !== null) {
            abort_unless(
                AcademicTerm::query()
                    ->whereKey($module->academic_term_id)
                    ->whereIn('status', [AcademicTerm::STATUS_ACTIVE, AcademicTerm::STATUS_ARCHIVED])
                    ->exists(),
                404,
            );
        }
    }

    private function ensureModuleBelongsToActiveTerm(Module $module): void
    {
        if ($module->academic_term_id !== null) {
            abort_unless(
                AcademicTerm::query()
                    ->whereKey($module->academic_term_id)
                    ->where('status', AcademicTerm::STATUS_ACTIVE)
                    ->exists(),
                404,
            );
        }
    }

    private function activeTermForDepartment(int $departmentId): ?AcademicTerm
    {
        return AcademicTerm::query()
            ->where('department_id', $departmentId)
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->first();
    }
}
