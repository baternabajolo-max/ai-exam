<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Question;
use App\Models\QuestionBankItem;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\QuestionBankItemDisabledNotification;
use App\Services\QuestionBankQualityAnalyzer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class QuestionBankController extends Controller
{
    public function __construct(private QuestionBankQualityAnalyzer $qualityAnalyzer) {}

    public function index(Request $request): View|RedirectResponse
    {
        $data = $this->questionBankData($request);
        if ($data['selectedTopic'] !== null) {
            return redirect()->route('admin.question-bank.topics.show', array_filter([
                'topic' => $data['selectedTopic'],
                'faculty_id' => $data['selectedFacultyId'],
                'course_id' => $data['selectedScopeKind'] === 'program'
                    ? $data['selectedCourseId']
                    : null,
                'program_scope' => $data['selectedScopeKind'] === 'program'
                    ? null
                    : $data['selectedProgramScope'],
                'folder_status' => $data['folderStatus'] === 'archived' ? 'archived' : null,
                'academic_year' => $data['archiveAcademicYear'],
            ]));
        }

        return view('admin.question-bank.index', $data + ['showTopicPage' => false]);
    }

    public function showTopic(Request $request, Topic $topic): View
    {
        $this->ensureFacultyCanUseCourse($request->user(), $topic->course_id);
        abort_unless($topic->is_folder, 404);
        if ($topic->archived_at !== null && ! $request->query->has('folder_status')) {
            $request->query->set('folder_status', 'archived');
        }
        $request->query->set('course_id', (string) $topic->course_id);
        $request->query->set('topic_id', (string) $topic->id);
        $courseHasMajors = Course::query()
            ->whereKey($topic->course_id)
            ->whereHas('majors')
            ->exists();
        if ($courseHasMajors) {
            $request->query->set(
                'program_scope',
                $topic->course_id.':'.($topic->major_id ?? 'shared'),
            );
        } else {
            $request->query->set('program_scope', (string) $topic->course_id);
        }

        return view('admin.question-bank.index', $this->questionBankData($request) + ['showTopicPage' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function questionBankData(Request $request, bool $readOnly = false): array
    {
        $user = $request->user();
        abort_unless($readOnly ? $user->role === 'super-admin' : $user->role === 'admin', 404);
        $rules = [
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'faculty_id' => ['nullable', 'integer', 'exists:users,id'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'health' => ['nullable', Rule::in(['all', 'healthy', 'needs_review', 'flagged', 'untested'])],
            'folder_status' => ['nullable', Rule::in(['active', 'archived'])],
            'academic_year' => ['nullable', 'string', 'max:32'],
        ];
        if ($readOnly) {
            $rules['department_id'] = ['nullable', 'integer', 'exists:departments,id'];
        }
        $validated = $request->validate($rules);

        if ($readOnly) {
            $departments = Department::query()->orderBy('name')->get(['id', 'name']);
            $selectedDepartmentId = isset($validated['department_id'])
                ? (int) $validated['department_id']
                : null;
            abort_if(isset($validated['course_id']) && $selectedDepartmentId === null, 404);
            $filterCourses = Course::query()
                ->with('majors:id,course_id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'department_id']);
            $courses = $selectedDepartmentId === null
                ? collect()
                : $filterCourses->where('department_id', $selectedDepartmentId)->values();
        } else {
            abort_unless($user->role === 'admin', 404);
            $departments = collect();
            $filterCourses = collect();
            $selectedDepartmentId = null;
            $courses = $user->department_id === null
                ? collect()
                : Course::query()
                    ->where('department_id', $user->department_id)
                    ->whereIn('id', $user->managedCourseIds())
                    ->with('majors:id,course_id,name')
                    ->orderBy('name')
                    ->get(['id', 'name', 'department_id']);
        }

        $programOptions = [];
        $programCourses = $readOnly ? $filterCourses : $courses;
        foreach ($programCourses as $availableCourse) {
            if ($availableCourse->majors->isEmpty()) {
                $programOptions[] = [
                    'value' => (string) $availableCourse->id,
                    'label' => $availableCourse->name,
                    'course_id' => $availableCourse->id,
                    'major_id' => null,
                    'scope' => 'program',
                    'department_id' => $availableCourse->department_id,
                ];

                continue;
            }

            foreach ($availableCourse->majors as $major) {
                $programOptions[] = [
                    'value' => $availableCourse->id.':'.$major->id,
                    'label' => $availableCourse->name.' — '.$major->name,
                    'course_id' => $availableCourse->id,
                    'major_id' => $major->id,
                    'scope' => 'major',
                    'department_id' => $availableCourse->department_id,
                ];
            }

            $programOptions[] = [
                'value' => $availableCourse->id.':shared',
                'label' => $availableCourse->name.' — Shared across majors',
                'course_id' => $availableCourse->id,
                'major_id' => null,
                'scope' => 'shared',
                'department_id' => $availableCourse->department_id,
            ];
            $programOptions[] = [
                'value' => $availableCourse->id.':all',
                'label' => $availableCourse->name.' — All majors',
                'course_id' => $availableCourse->id,
                'major_id' => null,
                'scope' => 'all',
                'department_id' => $availableCourse->department_id,
            ];
        }

        $selectedCourseId = isset($validated['course_id'])
            ? (int) $validated['course_id']
            : (! $readOnly && ! $request->query->has('course_id') && $courses->count() === 1
                ? $courses->first()->id
                : null);
        $selectedProgramScope = null;
        $selectedMajorId = null;
        $selectedScopeKind = 'all';
        if ($readOnly && isset($validated['program_scope'])) {
            $selectedOption = collect($programOptions)->firstWhere('value', $validated['program_scope']);
            abort_if(
                $selectedOption === null
                    || (int) $selectedOption['department_id'] !== $selectedDepartmentId
                    || (isset($validated['course_id']) && (int) $validated['course_id'] !== $selectedOption['course_id']),
                404,
            );
            $selectedCourseId = $selectedOption['course_id'];
            $selectedMajorId = $selectedOption['major_id'];
            $selectedScopeKind = $selectedOption['scope'];
            $selectedProgramScope = $selectedScopeKind === 'all' ? null : $selectedOption['value'];
        } elseif (! $readOnly && isset($validated['program_scope'])) {
            $selectedOption = collect($programOptions)->firstWhere('value', $validated['program_scope']);
            abort_if($selectedOption === null, 404);
            $selectedCourseId = $selectedOption['course_id'];
            $selectedMajorId = $selectedOption['major_id'];
            $selectedProgramScope = $selectedOption['value'];
            $selectedScopeKind = $selectedOption['scope'];
        } elseif ($selectedCourseId !== null) {
            $selectedCourse = $courses->firstWhere('id', $selectedCourseId);
            abort_if($selectedCourse === null, 404);
            $selectedScopeKind = $selectedCourse->majors->isEmpty() ? 'program' : 'all';
            $selectedProgramScope = $selectedScopeKind === 'program'
                ? (string) $selectedCourseId
                : ($readOnly ? null : $selectedCourseId.':all');
        }
        $selectedProgramLabel = collect($programOptions)
            ->firstWhere('value', $selectedProgramScope)['label'] ?? null;
        $course = $courses->firstWhere('id', $selectedCourseId);
        $activeTermForSelectedCourse = $course === null
            ? null
            : AcademicTerm::query()
                ->where('department_id', $course->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->whereHas('activeCourses', fn (Builder $query) => $query
                    ->where('courses.id', $selectedCourseId))
                ->first();
        $copyAvailableMajorIds = [];
        if (! $readOnly && $course !== null && $activeTermForSelectedCourse !== null) {
            $activeCourseOffering = $activeTermForSelectedCourse->activeCourses()
                ->where('courses.id', $course->id)
                ->first(['courses.id']);
            if ($activeCourseOffering !== null) {
                $majorOfferings = DB::table('academic_term_course_majors')
                    ->where('academic_term_id', $activeTermForSelectedCourse->id)
                    ->where('course_id', $course->id)
                    ->get(['major_id', 'ended_at'])
                    ->keyBy('major_id');

                foreach ($course->majors as $major) {
                    $majorOffering = $majorOfferings->get($major->id);
                    $isMajorActive = $majorOffering !== null
                        ? $majorOffering->ended_at === null
                        : ! $activeCourseOffering->pivot->majors_restricted;
                    if ($isMajorActive) {
                        $copyAvailableMajorIds[] = (int) $major->id;
                    }
                }
            }
        }
        $facultyDepartmentId = $readOnly ? $selectedDepartmentId : $user->department_id;
        if ($readOnly) {
            $allFaculty = User::query()
                ->where('role', 'admin')
                ->with('handledCourses:id,department_id')
                ->orderBy('name')
                ->get(['id', 'name', 'department_id']);
            $facultyOptions = $allFaculty
                ->map(function (User $faculty): array {
                    $departmentIds = $faculty->handledCourses
                        ->pluck('department_id')
                        ->push($faculty->department_id)
                        ->filter()
                        ->unique()
                        ->map(static fn (int|string $departmentId): int => (int) $departmentId)
                        ->values()
                        ->all();

                    return [
                        'faculty' => $faculty,
                        'department_ids' => $departmentIds,
                    ];
                })
                ->filter(fn (array $option): bool => $option['department_ids'] !== [])
                ->values();
            $filterFaculty = $facultyDepartmentId === null
                ? collect()
                : $allFaculty
                    ->filter(fn (User $faculty): bool => (int) $faculty->department_id === $facultyDepartmentId
                        || $faculty->handledCourses->contains(
                            fn (Course $course): bool => (int) $course->department_id === $facultyDepartmentId,
                        ))
                    ->values();
        } else {
            $filterFaculty = $facultyDepartmentId === null
                ? collect()
                : User::query()
                    ->where('role', 'admin')
                    ->where(function (Builder $query) use ($facultyDepartmentId): void {
                        $query->where('department_id', $facultyDepartmentId)
                            ->orWhereHas('handledCourses', fn ($query) => $query
                                ->where('courses.department_id', $facultyDepartmentId));
                    })
                    ->orderBy('name')
                    ->get(['id', 'name', 'department_id']);
            $facultyOptions = collect();
        }
        $selectedFacultyId = isset($validated['faculty_id']) ? (int) $validated['faculty_id'] : null;
        $selectedFaculty = $selectedFacultyId === null
            ? null
            : $filterFaculty->firstWhere('id', $selectedFacultyId);
        $canFlagQuestions = $readOnly || (
            $user->role === 'admin'
            && $course !== null
            && $user->managesCourse((int) $course->id)
        );
        abort_if($selectedCourseId !== null && ! $courses->contains('id', $selectedCourseId), 404);
        abort_if($readOnly && $selectedCourseId !== null && $selectedDepartmentId === null, 404);
        abort_if(
            $selectedFacultyId !== null
                && ($selectedCourseId === null || $selectedFaculty === null),
            404,
        );
        $selectedTopicId = isset($validated['topic_id']) ? (int) $validated['topic_id'] : null;
        $selectedDifficulty = $validated['difficulty'] ?? null;
        $selectedHealth = $validated['health'] ?? 'all';
        $folderStatus = $validated['folder_status'] ?? 'active';
        $archiveAcademicYear = $validated['academic_year'] ?? null;
        if ($folderStatus !== 'archived' && $archiveAcademicYear !== null) {
            throw ValidationException::withMessages([
                'academic_year' => 'Choose archived folders before filtering by academic year.',
            ]);
        }
        abort_if($selectedTopicId !== null && $selectedCourseId === null, 404);

        $activeTerm = $user->role === 'admin' && $user->department_id !== null
            ? AcademicTerm::query()
                ->where('department_id', $user->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->first()
            : null;
        $archivedAcademicYears = $selectedCourseId === null
            ? collect()
            : AcademicTerm::query()
                ->whereHas('topics', fn (Builder $query) => $query
                    ->where('course_id', $selectedCourseId)
                    ->where('is_folder', true)
                    ->whereNotNull('archived_at'))
                ->orderByDesc('academic_year')
                ->pluck('academic_year')
                ->unique()
                ->values();
        $topics = $selectedCourseId === null
            ? collect()
            : Topic::query()
                ->where('course_id', $selectedCourseId)
                ->where('is_folder', true)
                ->when($selectedScopeKind === 'major', fn ($query) => $query
                    ->where(fn (Builder $scopeQuery) => $scopeQuery
                        ->whereNull('major_id')
                        ->orWhere('major_id', $selectedMajorId)))
                ->when(in_array($selectedScopeKind, ['program', 'shared'], true), fn ($query) => $query
                    ->whereNull('major_id'))
                ->when($folderStatus === 'archived', fn ($query) => $query
                    ->whereNotNull('archived_at')
                    ->when($archiveAcademicYear !== null, fn ($query) => $query
                        ->whereHas('academicTerm', fn ($termQuery) => $termQuery
                            ->where('academic_year', $archiveAcademicYear))))
                ->when($folderStatus === 'active', fn ($query) => $query->whereNull('archived_at'))
                ->when(! $readOnly && $folderStatus === 'active' && $activeTerm !== null, fn ($query) => $query
                    ->where(fn ($termQuery) => $termQuery
                        ->whereNull('academic_term_id')
                        ->orWhere('academic_term_id', $activeTerm->id)))
                ->with(['createdBy:id,name', 'academicTerm:id,academic_year,status', 'major:id,name'])
                ->withCount([
                    'bankItems as questions_count' => fn ($query) => $query
                        ->when($selectedFacultyId !== null, fn ($query) => $query->where('author_id', $selectedFacultyId))
                        ->when($selectedScopeKind === 'major', fn ($query) => $query
                            ->where(fn (Builder $majorQuery) => $majorQuery
                                ->whereNull('major_id')
                                ->orWhere('major_id', $selectedMajorId)))
                        ->when(in_array($selectedScopeKind, ['program', 'shared'], true), fn ($query) => $query
                            ->whereNull('major_id')),
                    'questions as exam_snapshots_count',
                    'bankItems as linked_exam_snapshots_count' => fn ($query) => $query
                        ->whereHas('testQuestions'),
                    'bankItems as other_faculty_questions_count' => fn ($query) => $query
                        ->where(function (Builder $authorQuery) use ($user): void {
                            $authorQuery->whereNull('author_id')
                                ->orWhere('author_id', '!=', $user->id);
                        }),
                ])
                ->orderBy('name')
                ->get();
        $selectedTopic = $selectedTopicId === null
            ? null
            : $topics->firstWhere('id', $selectedTopicId);
        abort_if($selectedTopicId !== null && $selectedTopic === null, 404);
        $topicHasOtherFacultyQuestions = ! $readOnly && $selectedTopic !== null
            && (int) $selectedTopic->other_faculty_questions_count > 0;
        $topicHasExamUsage = $selectedTopic !== null
            && ((int) $selectedTopic->exam_snapshots_count > 0
                || (int) $selectedTopic->linked_exam_snapshots_count > 0);

        $itemsQuery = QuestionBankItem::query()
            ->where('course_id', $selectedCourseId)
            ->with([
                'author:id,name',
                'course:id,name',
                'major:id,name',
                'topicRecord:id,course_id,name',
            ]);
        if ($selectedScopeKind === 'major') {
            $itemsQuery->where(fn (Builder $majorQuery) => $majorQuery
                ->whereNull('major_id')
                ->orWhere('major_id', $selectedMajorId));
        } elseif (in_array($selectedScopeKind, ['program', 'shared'], true)) {
            $itemsQuery->whereNull('major_id');
        }
        if ($selectedTopic === null) {
            $itemsQuery->whereKey([]);
        } else {
            $itemsQuery->where('topic_id', $selectedTopic->id);
            if ($selectedDifficulty === 'medium') {
                $itemsQuery->where(function (Builder $query): void {
                    $query->whereIn('difficulty', ['medium', 'moderate'])
                        ->orWhereNull('difficulty');
                });
            } elseif ($selectedDifficulty !== null) {
                $itemsQuery->where('difficulty', $selectedDifficulty);
            }
        }
        if ($selectedFacultyId !== null) {
            $itemsQuery->where('author_id', $selectedFacultyId);
        }
        $perPage = 20;
        if ($selectedHealth === 'all') {
            $items = $itemsQuery->latest()->paginate($perPage)->withQueryString();
            $questionQualityMetrics = $this->qualityAnalyzer->analyze($items->getCollection());
        } else {
            $allItems = $itemsQuery->latest()->get();
            $allQualityMetrics = $this->qualityAnalyzer->analyze($allItems);
            $matchingItems = $allItems
                ->filter(fn (QuestionBankItem $item): bool => ($allQualityMetrics[$item->id]['quality_status'] ?? 'untested') === $selectedHealth)
                ->values();
            $currentPage = LengthAwarePaginator::resolveCurrentPage();
            $items = new LengthAwarePaginator(
                $matchingItems->forPage($currentPage, $perPage)->values(),
                $matchingItems->count(),
                $perPage,
                $currentPage,
                [
                    'path' => LengthAwarePaginator::resolveCurrentPath(),
                    'query' => $request->query(),
                ],
            );
            $pageItemIds = $items->getCollection()->modelKeys();
            $questionQualityMetrics = array_intersect_key($allQualityMetrics, array_fill_keys($pageItemIds, true));
        }

        return [
            'items' => $items,
            'questionQualityMetrics' => $questionQualityMetrics,
            'departments' => $departments,
            'filterCourses' => $filterCourses,
            'courses' => $courses,
            'programOptions' => $programOptions,
            'course' => $course,
            'selectedProgramScope' => $selectedProgramScope,
            'selectedProgramLabel' => $selectedProgramLabel,
            'selectedScopeKind' => $selectedScopeKind,
            'selectedMajorId' => $selectedMajorId,
            'canFlagQuestions' => $canFlagQuestions,
            'selectedDepartmentId' => $selectedDepartmentId,
            'selectedCourseId' => $selectedCourseId,
            'hasActiveTermForSelectedCourse' => $activeTermForSelectedCourse !== null,
            'copyAvailableMajorIds' => $copyAvailableMajorIds,
            'facultyOptions' => $facultyOptions,
            'filterFaculty' => $filterFaculty,
            'selectedFaculty' => $selectedFaculty,
            'selectedFacultyId' => $selectedFacultyId,
            'topics' => $topics,
            'selectedTopic' => $selectedTopic,
            'topicHasOtherFacultyQuestions' => $topicHasOtherFacultyQuestions,
            'topicHasExamUsage' => $topicHasExamUsage,
            'selectedDifficulty' => $selectedDifficulty,
            'selectedHealth' => $selectedHealth,
            'folderStatus' => $folderStatus,
            'archiveAcademicYear' => $archiveAcademicYear,
            'archivedAcademicYears' => $archivedAcademicYears,
            'readOnly' => $readOnly,
        ];
    }

    public function storeTopic(Request $request): RedirectResponse
    {
        $faculty = $request->user();
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        $courseId = (int) $validated['course_id'];
        $this->ensureFacultyCanUseCourse($faculty, $courseId);
        $programScope = $this->validatedProgramScope($validated['program_scope'] ?? null, $courseId, $faculty);
        $scopePart = $programScope === null ? null : (explode(':', $programScope, 2)[1] ?? null);
        if (
            Course::query()->whereKey($courseId)->whereHas('majors')->exists()
            && ($programScope === null || $scopePart === 'all')
        ) {
            throw ValidationException::withMessages([
                'program_scope' => 'Choose a major or the shared-across-majors scope before creating a folder.',
            ]);
        }
        $majorId = $scopePart !== null && ctype_digit($scopePart) ? (int) $scopePart : null;
        $activeTerm = $faculty->department_id === null
            ? null
            : AcademicTerm::query()
                ->where('department_id', $faculty->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->first();
        $termSetupExists = $faculty->department_id !== null
            && AcademicTerm::query()->where('department_id', $faculty->department_id)->exists();
        if ($activeTerm === null && $termSetupExists) {
            throw ValidationException::withMessages([
                'academic_term' => 'Create and activate an academic term before adding question-bank topics.',
            ]);
        }
        abort_unless(
            $activeTerm === null || $activeTerm->activeCourses()->where('courses.id', $courseId)->exists(),
            404,
        );

        $name = trim($validated['name']);
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Enter a topic name.',
            ]);
        }

        $nameKey = mb_strtolower($name, 'UTF-8');
        if (
            Topic::query()
                ->where('course_id', $courseId)
                ->when($activeTerm !== null, fn ($query) => $query->where('academic_term_id', $activeTerm->id))
                ->when($activeTerm === null, fn ($query) => $query->whereNull('academic_term_id'))
                ->where('major_scope_key', $majorId ?? 0)
                ->where('is_folder', true)
                ->where('name_key', $nameKey)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'name' => 'A topic with this name already exists in this program.',
            ]);
        }

        $topic = Topic::create([
            'course_id' => $courseId,
            'major_id' => $majorId,
            'academic_term_id' => $activeTerm?->id,
            'created_by' => $faculty->id,
            'is_folder' => true,
            'name' => $name,
        ]);

        return redirect()->route('admin.question-bank.index', $programScope === null
            ? ['course_id' => $courseId]
            : ['program_scope' => $programScope])
            ->with('success', 'Topic created. You can now add questions.');
    }

    public function updateTopic(Request $request, Topic $topic): RedirectResponse
    {
        $user = $request->user();
        $isArchived = $topic->archived_at !== null;
        if ($isArchived) {
            $this->ensureFacultyCanManageTopic($user, $topic);
        } else {
            $this->ensureFacultyOwnsTopic($user, $topic);
        }
        $termDepartmentId = $user->role === 'super-admin'
            ? $topic->course()->value('department_id')
            : $user->department_id;
        $activeTerm = null;
        if (! $isArchived) {
            $activeTerm = AcademicTerm::query()
                ->where('department_id', $termDepartmentId)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->first();
            $termSetupExists = AcademicTerm::query()
                ->where('department_id', $termDepartmentId)
                ->exists();
            if ($activeTerm === null && $termSetupExists) {
                throw ValidationException::withMessages([
                    'academic_term' => 'Activate an academic term before editing question-bank topics.',
                ]);
            }
            abort_unless(
                $activeTerm === null || $activeTerm->activeCourses()->where('courses.id', $topic->course_id)->exists(),
                404,
            );
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);
        $name = trim($validated['name']);
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Enter a topic name.',
            ]);
        }

        $nameKey = mb_strtolower($name, 'UTF-8');
        $targetTermId = $topic->academic_term_id ?? $activeTerm?->id;
        if (
            Topic::query()
                ->where('course_id', $topic->course_id)
                ->when($targetTermId !== null, fn ($query) => $query->where('academic_term_id', $targetTermId))
                ->when($targetTermId === null, fn ($query) => $query->whereNull('academic_term_id'))
                ->where('major_scope_key', $topic->major_scope_key)
                ->where('is_folder', true)
                ->where('name_key', $nameKey)
                ->where('id', '!=', $topic->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'name' => 'A topic with this name already exists in this program.',
            ]);
        }

        DB::transaction(function () use ($topic, $name, $activeTerm, $isArchived): void {
            $topic->name = $name;
            $topic->academic_term_id ??= $activeTerm?->id;
            $topic->save();
            $topic->bankItems()->update(['topic' => $name]);
            if (! $isArchived) {
                $this->promoteLegacyQuestionArchives($topic);
            }
        });

        $topic->refresh();

        $redirect = $user->role === 'super-admin' || $isArchived
            ? redirect()->back()
            : redirect()->route('admin.question-bank.topics.show', array_filter([
                'topic' => $topic,
                'folder_status' => $topic->archived_at !== null ? 'archived' : null,
                'academic_year' => $topic->archived_at !== null
                    ? $topic->academicTerm()->value('academic_year')
                    : null,
            ]));

        return $redirect->with('success', 'Topic folder updated.');
    }

    public function copyArchivedTopic(Request $request, Topic $topic): RedirectResponse
    {
        $faculty = $request->user();
        abort_unless($faculty->role === 'admin', 404);
        $this->ensureFacultyCanManageTopic($faculty, $topic);
        abort_unless($topic->archived_at !== null, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
            'academic_year' => ['nullable', 'string', 'max:20'],
        ]);
        $courseId = (int) $topic->course_id;
        $programScope = $this->validatedProgramScope($validated['program_scope'] ?? null, $courseId, $faculty);
        if ($topic->major_id !== null && $programScope !== null) {
            [, $scope] = array_pad(explode(':', $programScope, 2), 2, null);
            abort_unless($scope === 'all' || (int) $scope === (int) $topic->major_id, 404);
        }

        $name = trim($validated['name']);
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Enter a topic name.',
            ]);
        }

        DB::transaction(function () use ($topic, $faculty, $name, $courseId): void {
            $sourceTopic = Topic::query()->whereKey($topic->id)->lockForUpdate()->firstOrFail();
            abort_unless($sourceTopic->archived_at !== null, 404);

            $targetTerm = AcademicTerm::query()
                ->where('department_id', $faculty->department_id)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->whereHas('activeCourses', fn (Builder $query) => $query
                    ->where('courses.id', $courseId))
                ->lockForUpdate()
                ->first();
            if ($targetTerm === null) {
                throw ValidationException::withMessages([
                    'academic_term' => 'The program must be active in an academic year before this folder can be copied.',
                ]);
            }

            $activeCourseOffering = $targetTerm->activeCourses()
                ->where('courses.id', $courseId)
                ->first(['courses.id']);
            abort_unless($activeCourseOffering !== null, 404);

            if ($sourceTopic->major_id !== null
                && ! $targetTerm->offersMajorForCourse($courseId, (int) $sourceTopic->major_id)) {
                throw ValidationException::withMessages([
                    'academic_term' => 'The folder’s major must be active in the current academic year before it can be copied.',
                ]);
            }

            if ($sourceTopic->major_id === null
                && Course::query()->whereKey($courseId)->whereHas('majors')->exists()) {
                $majorOfferings = DB::table('academic_term_course_majors')
                    ->where('academic_term_id', $targetTerm->id)
                    ->where('course_id', $courseId)
                    ->get(['major_id', 'ended_at'])
                    ->keyBy('major_id');
                $hasActiveMajor = false;
                foreach (DB::table('majors')->where('course_id', $courseId)->pluck('id') as $majorId) {
                    $majorOffering = $majorOfferings->get($majorId);
                    if ($majorOffering !== null
                        ? $majorOffering->ended_at === null
                        : ! $activeCourseOffering->pivot->majors_restricted) {
                        $hasActiveMajor = true;
                        break;
                    }
                }

                if (! $hasActiveMajor) {
                    throw ValidationException::withMessages([
                        'academic_term' => 'At least one major in this program must be active before this shared folder can be copied.',
                    ]);
                }
            }

            $nameKey = mb_strtolower($name, 'UTF-8');
            if (Topic::query()
                ->where('course_id', $courseId)
                ->where('academic_term_id', $targetTerm->id)
                ->where('major_scope_key', $sourceTopic->major_scope_key)
                ->where('is_folder', true)
                ->where('name_key', $nameKey)
                ->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'A folder with this name already exists in the active academic year.',
                ]);
            }

            $copiedTopic = Topic::create([
                'course_id' => $courseId,
                'major_id' => $sourceTopic->major_id,
                'academic_term_id' => $targetTerm->id,
                'created_by' => $faculty->id,
                'is_folder' => true,
                'name' => $name,
            ]);

            foreach ($sourceTopic->bankItems()->lockForUpdate()->get() as $item) {
                $copiedTopic->bankItems()->create([
                    'course_id' => $item->course_id,
                    'major_id' => $item->major_id,
                    'author_id' => $faculty->id,
                    'subtopic_id' => $item->subtopic_id,
                    'question' => $item->question,
                    'options' => $item->options,
                    'correct_answer' => $item->correct_answer,
                    'explanation' => $item->explanation,
                    'topic' => $name,
                    'image_path' => $item->image_path,
                    'difficulty' => $item->difficulty,
                    'is_active' => $item->is_active,
                    'needs_revision' => $item->needs_revision,
                    'archived_at' => null,
                    'archived_by' => null,
                    'archive_source' => null,
                ]);
            }
        });

        return redirect()->route('admin.question-bank.index', array_filter([
            'program_scope' => $programScope,
            'course_id' => $programScope === null ? $courseId : null,
            'folder_status' => 'archived',
            'academic_year' => $validated['academic_year'] ?? null,
        ]))->with('success', 'Topic folder copied to the active academic year.');
    }

    public function destroyTopic(Request $request, Topic $topic): RedirectResponse
    {
        $faculty = $request->user();
        $this->ensureFacultyCanManageTopic($faculty, $topic);
        $courseId = $topic->course_id;
        $wasArchived = $topic->archived_at !== null;
        $archiveAcademicYear = $wasArchived
            ? $topic->academicTerm()->value('academic_year')
            : null;
        $imagePaths = DB::transaction(function () use ($topic, $faculty): array {
            $lockedTopic = Topic::query()->whereKey($topic->id)->lockForUpdate()->firstOrFail();
            $bankItems = $lockedTopic->bankItems()
                ->lockForUpdate()
                ->get(['id', 'image_path']);

            $hasQuestionsByOtherFaculty = $lockedTopic->bankItems()
                ->where(function (Builder $query) use ($faculty): void {
                    $query->whereNull('author_id')
                        ->orWhere('author_id', '!=', $faculty->id);
                })
                ->exists();
            $isSharedAcrossMajors = $lockedTopic->major_id === null
                && Course::query()
                    ->whereKey($lockedTopic->course_id)
                    ->whereHas('majors')
                    ->exists();
            $isMajorSpecificFolder = $lockedTopic->major_id !== null;
            if (
                $faculty->role !== 'super-admin'
                && $hasQuestionsByOtherFaculty
                && ! $isSharedAcrossMajors
                && ! $isMajorSpecificFolder
            ) {
                throw ValidationException::withMessages([
                    'topic' => 'This shared folder contains questions from other faculty and cannot be deleted.',
                ]);
            }

            $lockedTopic->bankItems()->delete();
            $lockedTopic->delete();

            return $bankItems->pluck('image_path')->filter()->unique()->values()->all();
        });

        foreach ($imagePaths as $imagePath) {
            $this->deleteQuestionImageWhenUnreferenced($imagePath, null);
        }

        $redirect = $faculty->role === 'super-admin'
            ? redirect()->back()
            : redirect()->route('admin.question-bank.index', array_filter([
                'course_id' => $courseId,
                'folder_status' => $wasArchived ? 'archived' : null,
                'academic_year' => $archiveAcademicYear,
            ]));

        return $redirect->with('success', 'Topic folder and its bank questions were deleted. Existing exam copies remain unchanged.');
    }

    public function updateStatus(Request $request, QuestionBankItem $questionBankItem): RedirectResponse
    {
        $user = $request->user();
        if ($user->role === 'admin') {
            $this->ensureFacultyOwnsQuestion($user, $questionBankItem);
        } else {
            abort_unless($user->role === 'super-admin', 404);
        }
        abort_if($questionBankItem->topic_id === null, 404);
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $wasActive = $questionBankItem->is_active;
        $isActive = (bool) $validated['is_active'];
        $questionBankItem->update(['is_active' => $isActive]);

        if ($user->role === 'super-admin' && $wasActive && ! $isActive && $questionBankItem->author !== null) {
            $questionBankItem->author->notify(new QuestionBankItemDisabledNotification($questionBankItem, $user));
        }

        $topic = $questionBankItem->topicRecord;
        $archivedTopicContext = $topic?->archived_at !== null
            ? [
                'folder_status' => 'archived',
                'academic_year' => $topic->academicTerm?->academic_year,
            ]
            : [];
        $redirect = $user->role === 'super-admin'
            ? redirect()->route('super-admin.question-bank.index', array_filter([
                'department_id' => $questionBankItem->course()->value('department_id'),
                'course_id' => $questionBankItem->course_id,
                'topic_id' => $questionBankItem->topic_id,
            ] + $archivedTopicContext))
            : redirect()->route('admin.question-bank.topics.show', [
                'topic' => $questionBankItem->topic_id,
                'program_scope' => $this->programScopeForQuestion($questionBankItem),
            ] + $archivedTopicContext);

        return $redirect->with('success', $isActive ? 'Question enabled for future exams.' : 'Question disabled for future exams.');
    }

    public function updateTopicArchiveStatus(Request $request, Topic $topic): RedirectResponse
    {
        $user = $request->user();
        $this->ensureFacultyOwnsTopic($user, $topic);
        $validated = $request->validate([
            'archived' => ['required', 'boolean'],
        ]);
        $isArchived = (bool) $validated['archived'];

        DB::transaction(function () use ($topic, $user, $isArchived): void {
            $lockedTopic = Topic::query()->whereKey($topic->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $lockedTopic->is_folder
                    && ($user->role === 'super-admin' || (int) $lockedTopic->created_by === (int) $user->id),
                404,
            );

            $termDepartmentId = $user->role === 'super-admin'
                ? $lockedTopic->course()->value('department_id')
                : $user->department_id;
            $termQuery = AcademicTerm::query()
                ->where('department_id', $termDepartmentId)
                ->where('status', AcademicTerm::STATUS_ACTIVE);
            if ($lockedTopic->academic_term_id === null) {
                $termQuery->whereHas('activeCourses', fn (Builder $query) => $query
                    ->where('courses.id', $lockedTopic->course_id));
            } else {
                $termQuery->whereKey($lockedTopic->academic_term_id);
            }
            $term = $termQuery->lockForUpdate()->first();
            if ($term === null && $lockedTopic->academic_term_id === null) {
                throw ValidationException::withMessages([
                    'topic' => 'An active academic year must include this program before the folder can be archived.',
                ]);
            }
            abort_unless($term !== null, 404);

            if ($isArchived) {
                if ($lockedTopic->archived_at !== null) {
                    throw ValidationException::withMessages([
                        'topic' => 'This folder is already archived.',
                    ]);
                }

                if ($lockedTopic->academic_term_id === null) {
                    $hasDuplicateFolder = Topic::query()
                        ->where('course_id', $lockedTopic->course_id)
                        ->where('academic_term_id', $term->id)
                        ->where('major_scope_key', $lockedTopic->major_scope_key)
                        ->where('name_key', $lockedTopic->name_key)
                        ->where('is_folder', true)
                        ->where('id', '!=', $lockedTopic->id)
                        ->exists();
                    if ($hasDuplicateFolder) {
                        throw ValidationException::withMessages([
                            'topic' => 'A folder with this name already exists in the active academic year. Rename it before archiving.',
                        ]);
                    }

                    $lockedTopic->academic_term_id = $term->id;
                }

                $lockedTopic->update([
                    'archived_at' => now(),
                    'archived_by' => $user->id,
                    'archive_source' => 'manual',
                ]);
            } else {
                if ($lockedTopic->archive_source !== 'manual') {
                    throw ValidationException::withMessages([
                        'topic' => 'Folders archived when an academic offering ended are restored when that offering is reactivated.',
                    ]);
                }

                $lockedTopic->update([
                    'archived_at' => null,
                    'archived_by' => null,
                    'archive_source' => null,
                ]);
            }

            $lockedTopic->bankItems()
                ->whereNotNull('archived_at')
                ->update([
                    'archived_at' => null,
                    'archived_by' => null,
                    'archive_source' => null,
                ]);
        });

        return back()->with('success', $isArchived ? 'Topic folder and its questions were archived.' : 'Topic folder restored.');
    }

    public function updateRevisionFlag(Request $request, QuestionBankItem $questionBankItem): JsonResponse
    {
        $this->ensureCanFlagQuestion($request->user(), $questionBankItem);
        abort_if($questionBankItem->topic_id === null, 404);
        $validated = $request->validate([
            'needs_revision' => ['required', 'boolean'],
        ]);

        $questionBankItem->update([
            'needs_revision' => (bool) $validated['needs_revision'],
        ]);
        $qualityMetrics = $this->qualityAnalyzer->analyze(collect([$questionBankItem]))[$questionBankItem->id];

        return response()->json([
            'needs_revision' => $questionBankItem->needs_revision,
            'quality_status' => $qualityMetrics['quality_status'],
            'unflagged_quality_status' => $qualityMetrics['unflagged_quality_status'],
        ]);
    }

    public function adminIndex(Request $request): View
    {
        $data = $this->questionBankData($request, true);

        return view('admin.question-bank.index', $data + [
            'showTopicPage' => $data['selectedTopic'] !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $faculty = $request->user();
        $data = $this->validatedQuestionData($request, $faculty);
        $questionImage = $data['question_image'];
        $programScope = $data['program_scope'];
        unset($data['question_image'], $data['remove_question_image'], $data['program_scope']);
        if ($questionImage !== null) {
            $data['image_path'] = $this->storeQuestionImage($questionImage);
        }

        QuestionBankItem::create([
            ...$data,
            'author_id' => $faculty->id,
        ]);

        return redirect()->route('admin.question-bank.topics.show', array_filter([
            'topic' => $data['topic_id'],
            'program_scope' => $programScope,
        ]))
            ->with('success', 'Question added to your program bank.');
    }

    public function update(Request $request, QuestionBankItem $questionBankItem): RedirectResponse
    {
        $faculty = $request->user();
        $this->ensureFacultyOwnsQuestion($faculty, $questionBankItem);
        $data = $this->validatedQuestionData($request, $faculty);
        $questionImage = $data['question_image'];
        $removeQuestionImage = $data['remove_question_image'];
        $programScope = $data['program_scope'];
        unset($data['question_image'], $data['remove_question_image'], $data['program_scope']);
        if ($questionImage !== null) {
            $data['image_path'] = $this->storeQuestionImage($questionImage);
        } elseif ($removeQuestionImage) {
            $data['image_path'] = null;
        }

        $previousImagePath = $questionBankItem->image_path;
        $questionBankItem->update($data);
        $this->deleteQuestionImageWhenUnreferenced($previousImagePath, $questionBankItem->image_path);

        return redirect()->route('admin.question-bank.topics.show', array_filter([
            'topic' => $data['topic_id'],
            'program_scope' => $programScope,
        ]))
            ->with('success', 'Question bank item updated. Existing exams remain unchanged.');
    }

    public function destroy(Request $request, QuestionBankItem $questionBankItem): RedirectResponse
    {
        $this->ensureFacultyOwnsQuestion($request->user(), $questionBankItem);
        abort_if($questionBankItem->topicRecord?->archived_at !== null, 404);
        $imagePath = $questionBankItem->image_path;
        $questionBankItem->delete();
        $this->deleteQuestionImageWhenUnreferenced($imagePath, null);

        return back()->with('success', 'Question removed from the bank. Existing exams remain unchanged.');
    }

    /**
     * @return array{course_id: int, major_id?: ?int, topic_id: int, question: string, options: array<int, string>, correct_answer: string, explanation: ?string, topic: string, difficulty: string, question_image: ?UploadedFile, remove_question_image: bool, program_scope: ?string}
     */
    private function validatedQuestionData(Request $request, User $faculty): array
    {
        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'major_id' => ['nullable', 'integer', 'exists:majors,id'],
            'program_scope' => ['nullable', 'regex:/^[1-9][0-9]*(?::(?:all|shared|[1-9][0-9]*))?$/'],
            'topic_id' => ['required', 'integer', 'exists:topics,id'],
            'question' => ['required', 'string', 'max:5000'],
            'options' => ['required', 'array', 'size:4'],
            'options.*' => ['required', 'string', 'max:255', 'distinct'],
            'correct_choice' => ['required', Rule::in(['A', 'B', 'C', 'D'])],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'moderate', 'hard'])],
            'question_image' => [
                'nullable',
                File::image()
                    ->max(5120)
                    ->dimensions(Rule::dimensions()->maxWidth(4096)->maxHeight(4096)),
                'mimes:jpg,jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
            ],
            'remove_question_image' => ['sometimes', 'boolean'],
        ]);

        $this->ensureFacultyCanUseCourse($faculty, (int) $validated['course_id']);
        $programScope = $this->validatedProgramScope(
            $validated['program_scope'] ?? null,
            (int) $validated['course_id'],
            $faculty,
        );
        if ($programScope !== null && (explode(':', $programScope, 2)[1] ?? null) === 'all') {
            throw ValidationException::withMessages([
                'program_scope' => 'Choose a specific major or the shared scope before creating a question.',
            ]);
        }
        $majorId = isset($validated['major_id']) ? (int) $validated['major_id'] : null;
        if ($programScope !== null) {
            $scopePart = explode(':', $programScope, 2)[1] ?? null;
            $scopeMajorId = $scopePart !== null && ctype_digit($scopePart)
                ? (int) $scopePart
                : null;
            if (array_key_exists('major_id', $validated) && $majorId !== $scopeMajorId) {
                throw ValidationException::withMessages([
                    'major_id' => 'Choose a major that matches the selected program scope.',
                ]);
            }
            $majorId = $scopeMajorId;
        }
        if ($majorId !== null) {
            $course = Course::query()->findOrFail($validated['course_id']);
            $course->majors()->whereKey($majorId)->firstOrFail();
        }
        $topic = Topic::query()
            ->whereKey($validated['topic_id'])
            ->where('course_id', $validated['course_id'])
            ->where('is_folder', true)
            ->first();
        if ($topic === null) {
            throw ValidationException::withMessages([
                'topic_id' => 'Choose a topic from the selected program.',
            ]);
        }
        if ($topic->archived_at !== null) {
            throw ValidationException::withMessages([
                'topic_id' => 'Questions cannot be changed while their topic folder is archived.',
            ]);
        }
        if ($topic->major_id !== $majorId) {
            throw ValidationException::withMessages([
                'topic_id' => 'Choose a folder for the selected major or shared scope.',
            ]);
        }

        $options = array_map('trim', array_values($validated['options']));
        if (count(array_unique(array_map(fn (string $option): string => mb_strtolower($option, 'UTF-8'), $options))) !== 4) {
            throw ValidationException::withMessages([
                'options' => 'Each answer choice must be different.',
            ]);
        }
        $difficulty = $validated['difficulty'] === 'moderate' ? 'medium' : $validated['difficulty'];

        $questionData = [
            'course_id' => (int) $validated['course_id'],
            'topic_id' => $topic->id,
            'question' => trim($validated['question']),
            'options' => $options,
            'correct_answer' => $options[array_search($validated['correct_choice'], ['A', 'B', 'C', 'D'], true)],
            'explanation' => $validated['explanation'] ?? null,
            'topic' => $topic->name,
            'difficulty' => $difficulty,
            'question_image' => $request->file('question_image'),
            'remove_question_image' => $request->boolean('remove_question_image'),
            'program_scope' => $programScope,
        ];
        if (array_key_exists('major_id', $validated) || $programScope !== null) {
            $questionData['major_id'] = $majorId;
        }

        return $questionData;
    }

    private function validatedProgramScope(?string $programScope, int $courseId, User $faculty): ?string
    {
        if ($programScope === null) {
            return null;
        }

        [$scopeCourseId, $scope] = array_pad(explode(':', $programScope, 2), 2, null);
        abort_unless((int) $scopeCourseId === $courseId, 404);
        $course = Course::query()
            ->whereKey($courseId)
            ->whereIn('id', $faculty->managedCourseIds())
            ->with('majors:id,course_id')
            ->firstOrFail();

        if ($scope === null) {
            abort_if($course->majors->isNotEmpty(), 404);
        } elseif (in_array($scope, ['all', 'shared'], true)) {
            abort_if($course->majors->isEmpty(), 404);
        } else {
            abort_unless($course->majors->contains('id', (int) $scope), 404);
        }

        return $programScope;
    }

    private function programScopeForQuestion(QuestionBankItem $questionBankItem): ?string
    {
        if ($questionBankItem->major_id !== null) {
            return $questionBankItem->course_id.':'.$questionBankItem->major_id;
        }

        $course = Course::query()
            ->withCount('majors')
            ->findOrFail($questionBankItem->course_id);

        return $course->majors_count > 0
            ? $questionBankItem->course_id.':shared'
            : null;
    }

    private function ensureFacultyCanUseCourse(User $faculty, int $courseId): void
    {
        abort_unless($faculty->managesCourse($courseId), 404);
    }

    private function storeQuestionImage(UploadedFile $image): string
    {
        $path = $image->store('question-bank-images', 'public');
        if (! is_string($path)) {
            throw new RuntimeException('Unable to store the question image.');
        }

        return $path;
    }

    private function deleteQuestionImageWhenUnreferenced(?string $previousPath, ?string $currentPath): void
    {
        if (
            $previousPath !== null
            && $previousPath !== $currentPath
            && ! Question::query()->where('image_path', $previousPath)->exists()
            && ! QuestionBankItem::query()->where('image_path', $previousPath)->exists()
        ) {
            Storage::disk('public')->delete($previousPath);
        }
    }

    private function ensureFacultyOwnsQuestion(User $faculty, QuestionBankItem $questionBankItem): void
    {
        abort_unless(
            $faculty->role === 'admin'
                && $questionBankItem->author_id === $faculty->id
                && $faculty->managesCourse((int) $questionBankItem->course_id),
            404,
        );
    }

    private function ensureCanFlagQuestion(User $user, QuestionBankItem $questionBankItem): void
    {
        $isQuestionAuthor = $questionBankItem->author_id !== null
            && (int) $questionBankItem->author_id === (int) $user->getKey();
        $isSuperAdmin = $user->role === 'super-admin';
        $isFacultyInSameDepartment = $user->role === 'admin'
            && $user->managesCourse((int) $questionBankItem->course_id);

        abort_unless(! $isQuestionAuthor && ($isSuperAdmin || $isFacultyInSameDepartment), 404);
    }

    private function ensureFacultyOwnsTopic(User $faculty, Topic $topic): void
    {
        $this->ensureFacultyCanManageTopic($faculty, $topic);
        if ($topic->academic_term_id !== null) {
            $departmentId = $faculty->role === 'super-admin'
                ? $topic->course()->value('department_id')
                : $faculty->department_id;
            abort_unless(AcademicTerm::query()
                ->whereKey($topic->academic_term_id)
                ->where('department_id', $departmentId)
                ->where('status', AcademicTerm::STATUS_ACTIVE)
                ->exists(), 404);
        }
    }

    private function ensureFacultyCanManageTopic(User $faculty, Topic $topic): void
    {
        $isSharedAcrossMajors = $topic->major_id === null
            && Course::query()
                ->whereKey($topic->course_id)
                ->whereHas('majors')
                ->exists();

        abort_unless(
            ($faculty->role === 'super-admin' && $topic->is_folder)
                || ($faculty->role === 'admin'
                    && $topic->is_folder
                    && $faculty->managesCourse((int) $topic->course_id)
                    && ((int) $topic->created_by === (int) $faculty->id || $isSharedAcrossMajors)),
            404,
        );
    }

    private function promoteLegacyQuestionArchives(Topic $topic): void
    {
        if ($topic->academic_term_id === null) {
            return;
        }

        $legacyArchive = $topic->bankItems()
            ->whereNotNull('archived_at')
            ->orderBy('archived_at')
            ->orderBy('id')
            ->first(['archived_at', 'archived_by']);

        if ($legacyArchive !== null && $topic->archived_at === null) {
            $topic->update([
                'archived_at' => $legacyArchive->archived_at,
                'archived_by' => $legacyArchive->archived_by,
                'archive_source' => 'manual',
            ]);
        }

        $topic->bankItems()
            ->whereNotNull('archived_at')
            ->update([
                'archived_at' => null,
                'archived_by' => null,
                'archive_source' => null,
            ]);
    }
}
