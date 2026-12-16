@extends('layouts.app')

@section('title', 'Academic Batch')

@section('content')
@php
    $termCounts = [
        'total' => $terms->count(),
        'active' => $terms->where('status', 'active')->count(),
        'draft' => $terms->where('status', 'draft')->count(),
        'archived' => $terms->where('status', 'archived')->count(),
    ];
    $selectedDepartment = $departments->firstWhere('id', (int) old('department_id')) ?? $departments->first();
    $selectedDepartmentId = $selectedDepartment?->id;
    $selectedAvailableAcademicYears = $selectedDepartmentId === null
        ? []
        : ($availableAcademicYearsByDepartment->get($selectedDepartmentId) ?? []);
    $setupColleges = $departments->mapWithKeys(function ($department) use (
        $availableAcademicYearsByDepartment,
        $existingAcademicTermsByDepartmentYear,
        $invalidAcademicTermsByDepartment,
    ): array {
        return [$department->id => [
            'name' => $department->name,
            'years' => array_values($availableAcademicYearsByDepartment->get($department->id) ?? []),
            'existingTermsByYear' => $existingAcademicTermsByDepartmentYear[$department->id] ?? [],
            'invalidYears' => array_values($invalidAcademicTermsByDepartment->get($department->id, [])),
            'programs' => $department->courses
                ->unique(fn ($course): string => \Illuminate\Support\Str::lower(trim($course->name)))
                ->map(fn ($course): array => [
                    'id' => $course->id,
                    'name' => $course->name,
                    'majors' => $course->majors
                        ->map(fn ($major): array => ['id' => $major->id, 'name' => $major->name])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ]];
    });
@endphp

<style>
    .academic-terms-page {
        --term-ink: #292331;
        --term-muted: #716b77;
        --term-accent: #71344f;
        --term-border: #ece7eb;
        color: var(--term-ink);
    }

    .term-eyebrow {
        color: var(--term-accent);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .term-surface {
        background: #fff;
        border: 1px solid var(--term-border);
        box-shadow: 0 5px 18px rgba(48, 30, 42, .04);
    }

    .term-summary-card {
        min-height: 7rem;
    }

    .term-summary-value {
        font-size: 1.65rem;
        font-variant-numeric: tabular-nums;
        font-weight: 750;
        line-height: 1.1;
    }

    .term-section-heading {
        color: var(--term-ink);
        font-weight: 750;
        letter-spacing: -.02em;
    }

    .term-college-tab {
        background: transparent;
        border: 0;
        border-bottom: 2px solid transparent;
        border-radius: 0 !important;
        color: #5e5661;
        flex: 0 0 auto;
        min-height: 2.5rem;
        padding: .35rem .15rem !important;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
        white-space: nowrap;
    }

    .term-college-tab:hover {
        border-bottom-color: #d7c6d0;
        color: var(--term-accent);
    }

    .term-college-tab:focus-visible,
    .term-toolbar-actions .btn:focus-visible {
        outline: 3px solid rgba(113, 52, 79, .25);
        outline-offset: 2px;
    }

    .term-college-tab[aria-pressed="true"] {
        border-bottom-color: var(--term-accent);
        color: var(--term-accent);
        font-weight: 700;
    }

    .term-college-count {
        background: #f3eff1;
        border-radius: 999px;
        color: #716b77;
        font-size: .7rem;
        font-variant-numeric: tabular-nums;
        font-weight: 700;
        min-width: 1.25rem;
        padding: .1rem .35rem;
        text-align: center;
    }

    .term-college-tab[aria-pressed="true"] .term-college-count {
        background: #f7f0f4;
        color: var(--term-accent);
    }

    .term-college-toolbar {
        align-items: center;
        display: flex;
        gap: 1.5rem;
        justify-content: space-between;
        margin-bottom: 1rem;
    }

    .term-college-tabs {
        align-items: center;
        border-bottom: 1px solid var(--term-border);
        display: flex;
        flex: 1 1 auto;
        gap: 1.25rem;
        min-width: 0;
        overflow-x: auto;
        overscroll-behavior-inline: contain;
        scrollbar-width: thin;
        white-space: nowrap;
    }

    .term-toolbar-actions {
        align-items: center;
        display: flex;
        flex: 0 0 auto;
        gap: .5rem;
    }

    .term-toolbar-actions .btn {
        border-radius: .55rem;
        font-weight: 600;
        min-height: 2.5rem;
        white-space: nowrap;
    }

    @keyframes term-panel-enter {
        from {
            opacity: 0;
            transform: translateY(4px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .term-program-panel:not([hidden]) {
        animation: term-panel-enter .18s ease-out;
    }

    .term-program-list {
        display: flex;
        flex-direction: column;
        gap: .5rem;
    }

    .term-program-entry {
        display: grid;
        gap: .5rem;
    }

    .term-program-option {
        align-items: center;
        background: #fff;
        border: 1px solid var(--term-border);
        border-radius: .55rem;
        cursor: pointer;
        display: flex;
        gap: .5rem;
        margin: 0;
        min-height: 2.5rem;
        max-width: 100%;
        padding: .45rem .65rem;
        transition: background-color .18s ease, border-color .18s ease;
    }

    .term-program-option:hover,
    .term-program-option:focus-within {
        background: #fbf8fa;
        border-color: #d7c6d0;
    }

    .term-program-option:has(.form-check-input:checked) {
        background: #fbf7f9;
        border-color: #cdb3c1;
    }

    .term-program-option .form-check-input {
        flex: 0 0 auto;
        margin: 0;
    }

    .term-major-options {
        background: #fbf9fa;
        border: 1px solid var(--term-border);
        border-radius: .65rem;
        display: grid;
        gap: .45rem;
        margin-left: 1.5rem;
        padding: .75rem;
    }

    .term-major-options[hidden] {
        display: none;
    }

    .term-major-option {
        align-items: center;
        display: flex;
        gap: .5rem;
        margin: 0;
        min-height: 2rem;
    }

    .term-table {
        min-width: 760px;
    }

    .term-table th {
        color: #736b77;
        font-size: .72rem;
        font-weight: 750;
        letter-spacing: .06em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .term-table td,
    .term-table th {
        padding: .9rem 1rem;
        vertical-align: middle;
    }

    .term-tabular {
        font-variant-numeric: tabular-nums;
    }

    .term-status-badge {
        min-width: 5.2rem;
    }

    .term-list-row {
        cursor: pointer;
    }

    .term-list-row:focus-visible {
        outline: 3px solid rgba(113, 52, 79, .35);
        outline-offset: -3px;
    }

    .term-action-button {
        min-height: 2.5rem;
        white-space: nowrap;
    }

    .term-program-detail {
        align-items: center;
        background: #fff;
        border: 1px solid var(--term-border);
        border-radius: .65rem;
        display: flex;
        flex-wrap: wrap;
        gap: .75rem;
        justify-content: space-between;
        min-height: 3.25rem;
        padding: .6rem .8rem;
    }

    .term-program-copy {
        min-width: 0;
    }

    .term-details-modal .modal-content {
        border: 1px solid var(--term-border);
        border-radius: 1rem;
        box-shadow: 0 1.25rem 3rem rgba(35, 25, 32, .2);
    }

    @media (max-width: 575.98px) {
        .term-hero-actions .btn {
            width: 100%;
        }
    }

    @media (max-width: 767.98px) {
        .term-college-toolbar {
            align-items: stretch;
            flex-direction: column;
            gap: .75rem;
        }

        .term-toolbar-actions {
            justify-content: flex-end;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .term-college-tab,
        .term-program-option {
            transition: none;
        }

        .term-program-panel:not([hidden]) {
            animation: none;
        }
    }
</style>

<main class="academic-terms-page container py-4 py-lg-5">
    <header class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
        <div>
            <p class="term-eyebrow mb-2">Academic Calendar</p>
            <h1 class="h2 fw-bold mb-2">Academic Batch</h1>
            <p class="text-secondary mb-0" style="max-width: 42rem;">
                Manage academic-year dates and program offerings across your colleges.
            </p>
        </div>
        <nav class="term-hero-actions d-flex flex-column flex-sm-row gap-2" aria-label="Academic batch actions">
            <a class="btn btn-primary px-4 py-2" href="#create-term">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                Create Batch
            </a>
            <a class="btn btn-outline-secondary px-4 py-2" href="#term-list">
                <i class="bi bi-list-ul me-1" aria-hidden="true"></i>
                Browse Batches
            </a>
        </nav>
    </header>

    @if (session('success'))
        <div class="alert alert-success d-flex align-items-center gap-2 rounded-3" role="status">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger rounded-3" role="alert">
            <p class="fw-semibold mb-1"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> The batch action could not be completed.</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="row g-3 mb-4" aria-label="Academic batch summary">
        @foreach ([
            ['label' => 'All Batches', 'value' => $termCounts['total'], 'helper' => 'Across all colleges', 'tone' => 'text-dark'],
            ['label' => 'Active', 'value' => $termCounts['active'], 'helper' => 'Currently in use', 'tone' => 'text-success'],
            ['label' => 'Drafts', 'value' => $termCounts['draft'], 'helper' => 'Awaiting activation', 'tone' => 'text-warning-emphasis'],
            ['label' => 'Archived', 'value' => $termCounts['archived'], 'helper' => 'Completed batches', 'tone' => 'text-secondary'],
        ] as $stat)
            <div class="col-6 col-xl-3">
                <article class="term-surface term-summary-card rounded-4 p-3 p-lg-4">
                    <p class="small text-secondary mb-2">{{ $stat['label'] }}</p>
                    <div class="d-flex align-items-end justify-content-between gap-2">
                        <p class="term-summary-value {{ $stat['tone'] }} mb-0">{{ $stat['value'] }}</p>
                        <span class="small text-secondary text-end">{{ $stat['helper'] }}</span>
                    </div>
                </article>
            </div>
        @endforeach
    </section>

    <section class="mb-4" id="create-term" aria-labelledby="create-term-heading">
        @if ($academicTermMigrationPending)
            <div class="alert alert-warning rounded-4" role="alert">
                Batch creation is paused until the pending system update is completed. Existing records have not been changed.
            </div>
        @endif

        @if ($departments->isEmpty())
            <div class="term-surface rounded-4 p-4 text-secondary">
                <p class="term-eyebrow mb-1">Batch Setup &amp; Program Offerings</p>
                <h2 class="h4 term-section-heading mb-2" id="create-term-heading">Set Up New Academic Batch</h2>
                Create or restore a college and add at least one program before setting up an academic batch.
            </div>
        @else
            <form
                action="{{ route('super-admin.academic-terms.store') }}"
                method="POST"
                class="term-surface rounded-4 overflow-hidden"
                id="academic-term-form"
                data-migration-pending="{{ $academicTermMigrationPending ? 'true' : 'false' }}"
            >
                @csrf
                <input type="hidden" name="department_id" id="term-department-id" value="{{ $selectedDepartmentId }}">

                <div class="p-3 p-lg-4">
                    <div class="mb-4">
                        <p class="term-eyebrow mb-1">Batch Setup &amp; Program Offerings</p>
                        <h2 class="h4 term-section-heading mb-1" id="create-term-heading">Set Up New Academic Batch</h2>
                        <p class="small text-secondary mb-0" id="term-setup-description">Start with a draft. Review its program offering before activation.</p>
                    </div>

                    <section aria-labelledby="shared-period-heading">
                        <div class="mb-3">
                            <h3 class="h6 fw-bold mb-1" id="shared-period-heading">Shared Batch Period</h3>
                            <p class="small text-secondary mb-0">These dates apply to the selected academic year and college.</p>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="academic-year">Academic Year</label>
                                <select id="academic-year" name="academic_year" class="form-select" required>
                                    <option value="" disabled @selected(old('academic_year') === null)>Choose an academic year</option>
                                    @foreach ($selectedAvailableAcademicYears as $academicYear)
                                        <option
                                            value="{{ $academicYear }}"
                                            @selected(old('academic_year') === $academicYear)
                                        >
                                            {{ $academicYear }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="starts-on">Starts On (Optional)</label>
                                <input id="starts-on" type="date" name="starts_on" class="form-control term-tabular" value="{{ old('starts_on') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="ends-on">Ends On (Optional)</label>
                                <input id="ends-on" type="date" name="ends_on" class="form-control term-tabular" value="{{ old('ends_on') }}">
                            </div>
                        </div>
                    </section>

                    <section class="border-top mt-4 pt-4" aria-labelledby="college-program-heading">
                        <h3 class="h6 fw-bold mb-2" id="college-program-heading">College Program</h3>

                        <div class="term-college-toolbar">
                            <div class="term-college-tabs" role="group" aria-label="Select college">
                                @foreach ($departments as $department)
                                    <button
                                        class="btn term-college-tab d-inline-flex align-items-center gap-2"
                                        type="button"
                                        data-college-tab="{{ $department->id }}"
                                        aria-pressed="{{ (int) $department->id === (int) $selectedDepartmentId ? 'true' : 'false' }}"
                                    >
                                        <span>{{ $department->name }}</span>
                                        <span class="term-college-count" aria-label="{{ count($setupColleges[$department->id]['programs']) }} available programs">
                                            {{ count($setupColleges[$department->id]['programs']) }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>

                            <div class="term-toolbar-actions">
                                <button class="btn btn-primary px-3" id="save-draft-term" type="submit">
                                    <i class="bi bi-save me-1" aria-hidden="true"></i>
                                    <span data-submit-label>Save Draft Batch</span>
                                </button>
                                <button class="btn btn-outline-secondary px-3" type="reset">Cancel</button>
                            </div>
                        </div>

                        <p class="small text-secondary mb-2" id="college-term-notice" role="status" aria-live="polite" hidden></p>

                        @foreach ($departments as $department)
                            @php
                                $selectedCourseIds = array_map('strval', (array) old('course_ids', []));
                                $uniquePrograms = $department->courses->unique(
                                    fn ($course): string => \Illuminate\Support\Str::lower(trim($course->name)),
                                );
                                $isSelectedDepartment = (int) $department->id === (int) $selectedDepartmentId;
                            @endphp
                            <fieldset
                                class="term-program-panel"
                                data-college-panel="{{ $department->id }}"
                                aria-label="Programs for {{ $department->name }}"
                                @if (! $isSelectedDepartment) hidden @endif
                            >
                                <legend class="small fw-semibold mb-2">{{ $department->name }} — Programs Offered</legend>
                                @if ($uniquePrograms->isNotEmpty())
                                    <div class="term-program-list">
                                        @foreach ($uniquePrograms as $course)
                                            @php
                                                $isCourseSelected = in_array((string) $course->id, $selectedCourseIds, true);
                                                $selectedMajorIds = array_map('strval', (array) old('major_ids.'.$course->id, []));
                                            @endphp
                                            <div class="term-program-entry" data-program-entry>
                                                <label class="term-program-option">
                                                    <input
                                                        class="form-check-input"
                                                        type="checkbox"
                                                        name="course_ids[]"
                                                        value="{{ $course->id }}"
                                                        data-program-checkbox
                                                        @checked($isCourseSelected)
                                                        @disabled(! $isSelectedDepartment)
                                                    >
                                                    <span class="small fw-medium">{{ $course->name }}</span>
                                                    <span class="small text-secondary" data-program-in-term hidden>
                                                        Program included in this batch
                                                    </span>
                                                </label>
                                                @if ($course->majors->isNotEmpty())
                                                    <fieldset
                                                        class="term-major-options"
                                                        data-major-options
                                                        aria-label="Majors offered for {{ $course->name }}"
                                                        @if (! $isCourseSelected) hidden @endif
                                                    >
                                                        <legend class="small fw-semibold mb-0">Choose one or more majors</legend>
                                                        @foreach ($course->majors as $major)
                                                            <label class="term-major-option small">
                                                                <input
                                                                    class="form-check-input"
                                                                    type="checkbox"
                                                                    name="major_ids[{{ $course->id }}][]"
                                                                    value="{{ $major->id }}"
                                                                    data-major-checkbox
                                                                    @checked(in_array((string) $major->id, $selectedMajorIds, true))
                                                                    @disabled(! $isSelectedDepartment || ! $isCourseSelected)
                                                                >
                                                                <span>{{ $major->name }}</span>
                                                                <span class="text-secondary" data-major-in-term hidden>
                                                                    Already offered
                                                                </span>
                                                            </label>
                                                        @endforeach
                                                        <p class="small text-danger mb-0" data-major-error hidden>
                                                            Select at least one major for this program.
                                                        </p>
                                                    </fieldset>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    <p class="small text-secondary mb-0" data-no-programs-available hidden>
                                        All programs in this college are already active or in a draft for this academic year.
                                    </p>
                                @else
                                    <p class="small text-secondary mb-0">Add a program to this college before creating its batch.</p>
                                @endif
                            </fieldset>
                        @endforeach
                    </section>
                </div>
            </form>
        @endif
    </section>

    <section id="term-list" aria-labelledby="term-list-heading">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-3">
            <div>
                <p class="term-eyebrow mb-1">Management</p>
                <h2 class="h4 term-section-heading mb-1" id="term-list-heading">Configured Batches</h2>
                <p class="text-secondary small mb-0">Review dates, college offerings, and batch status.</p>
            </div>
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filter batches by status">
                @foreach ([
                    ['label' => 'All', 'filter' => 'all'],
                    ['label' => 'Active', 'filter' => 'active'],
                    ['label' => 'Drafts', 'filter' => 'draft'],
                    ['label' => 'Archived', 'filter' => 'archived'],
                ] as $filter)
                    <button
                        class="btn btn-sm rounded-pill px-3 {{ $loop->first ? 'btn-dark' : 'btn-outline-secondary' }}"
                        type="button"
                        data-term-filter="{{ $filter['filter'] }}"
                        aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                    >
                        {{ $filter['label'] }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="term-surface rounded-4 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 term-table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Batch &amp; Academic Year</th>
                            <th scope="col">Duration</th>
                            <th scope="col">Colleges Configured</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody id="academic-terms-table">
                        @forelse ($terms as $term)
                            @php
                                $activePrograms = $term->activeCourses->unique(
                                    fn ($course): string => \Illuminate\Support\Str::lower(trim($course->name)),
                                )->values();
                                $activeProgramCount = $activePrograms->count();
                            @endphp
                            <tr
                                class="term-list-row"
                                data-term-row
                                data-status="{{ $term->status }}"
                                data-term-id="{{ $term->id }}"
                                data-term-template="{{ $term->id }}"
                                data-term-title="{{ $term->academic_year }} — {{ $term->department->name }}"
                                tabindex="0"
                                aria-expanded="false"
                                aria-haspopup="dialog"
                                aria-controls="academic-term-details-modal"
                                aria-label="Show details for {{ $term->academic_year }} at {{ $term->department->name }}"
                            >
                                <td>
                                    <span class="fw-semibold d-block">{{ $term->academic_year }}</span>
                                    <span class="small text-secondary">Academic year</span>
                                </td>
                                <td class="term-tabular">
                                    <span class="d-block">{{ $term->starts_on?->format('M j, Y') ?? 'Not set' }}</span>
                                    <span class="small text-secondary">to {{ $term->ends_on?->format('M j, Y') ?? 'Not set' }}</span>
                                </td>
                                <td>
                                    <span class="fw-medium">{{ $term->department->name }}</span>
                                    <span class="small text-secondary">
                                        {{ $activeProgramCount }} active {{ \Illuminate\Support\Str::plural('program', $activeProgramCount) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge rounded-pill term-status-badge px-3 py-2 {{ $term->status === 'active' ? 'text-bg-success' : ($term->status === 'archived' ? 'text-bg-secondary' : 'text-bg-warning') }}">
                                            {{ ucfirst($term->status) }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="py-5 text-center" colspan="4">
                                    <span class="fw-semibold d-block mb-1">No academic batches yet</span>
                                    <span class="small text-secondary">Create a draft above to begin offering programs for a batch.</span>
                                </td>
                            </tr>
                        @endforelse
                        @foreach ($terms->where('status', 'active') as $term)
                            @php
                                $endedOfferings = $endedOfferingsByTerm->get($term->id, collect());
                            @endphp
                            @if ($endedOfferings->isNotEmpty())
                                <tr
                                    class="term-list-row"
                                    data-term-row
                                    data-status="archived"
                                    data-term-id="ended-{{ $term->id }}"
                                    data-term-template="ended-{{ $term->id }}"
                                    data-term-title="{{ $term->academic_year }} — {{ $term->department->name }} — Ended offerings"
                                    tabindex="0"
                                    aria-expanded="false"
                                    aria-haspopup="dialog"
                                    aria-controls="academic-term-details-modal"
                                    aria-label="Show ended offerings for {{ $term->academic_year }} at {{ $term->department->name }}"
                                >
                                    <td>
                                        <span class="fw-semibold d-block">{{ $term->academic_year }}</span>
                                        <span class="small text-secondary">Ended offerings</span>
                                    </td>
                                    <td class="term-tabular">
                                        <span class="d-block">From active academic batch</span>
                                    </td>
                                    <td>
                                        <span class="fw-medium">{{ $term->department->name }}</span>
                                        <span class="small text-secondary">
                                            {{ $endedOfferings->count() }} ended {{ \Illuminate\Support\Str::plural('offering', $endedOfferings->count()) }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill term-status-badge px-3 py-2 text-bg-secondary">Ended</span>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        <tr id="term-filter-empty" hidden>
                            <td class="py-5 text-center text-secondary" colspan="4">No batches match this status filter.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<div class="d-none" aria-hidden="true">
    @foreach ($terms as $term)
        <template data-term-template="{{ $term->id }}">
            <section aria-label="Programs in {{ $term->department->name }}">
                <h3 class="h6 fw-semibold">{{ $term->department->name }}</h3>
                <p class="small text-secondary mb-3">
                    @if ($term->status === 'active')
                        End or reactivate majors independently. End programs without majors only when another program is active; use the college-batch action for the last offering.
                    @else
                        Review this batch's program offerings and available actions.
                    @endif
                </p>
                <div class="d-grid gap-2">
                    @foreach ($term->courses as $course)
                        @if (! ($term->status === 'active' && $course->majors->isEmpty() && $course->pivot->ended_at !== null))
                            @if (in_array($term->status, ['active', 'draft'], true) && $course->majors->isNotEmpty())
                            @php
                                $majorOfferings = $majorOfferingsByTermAndCourse->get($term->id.':'.$course->id, collect());
                                $displayMajors = $term->status === 'draft'
                                    ? ($course->pivot->majors_restricted
                                        ? $course->majors->filter(fn ($major): bool => $majorOfferings->has($major->id))
                                        : $course->majors)
                                    : ($term->status === 'active'
                                        ? $course->majors->filter(function ($major) use ($course, $majorOfferings): bool {
                                            $majorOffering = $majorOfferings->get($major->id);

                                            return $course->pivot->ended_at === null
                                                && ($majorOffering !== null
                                                    ? $majorOffering->ended_at === null
                                                    : ! $course->pivot->majors_restricted);
                                        })
                                        : $course->majors);
                            @endphp
                            @foreach ($displayMajors as $major)
                                <div class="term-program-detail">
                                    <div class="term-program-copy">
                                        <span class="fw-semibold">{{ $course->name }} — {{ $major->name }}</span>
                                    </div>
                                    @if ($term->status === 'active')
                                        <form
                                            action="{{ route('super-admin.academic-terms.majors.end', ['academicTerm' => $term, 'course' => $course, 'major' => $major]) }}"
                                            method="POST"
                                            data-confirm-title="End this major?"
                                            data-confirm-text="Only students and major-specific learning content for {{ $major->name }} will be affected. Other majors in this program will remain active."
                                            data-confirm-button="End major"
                                        >
                                            @csrf
                                            <button
                                                class="btn btn-sm btn-outline-danger term-action-button px-3"
                                                type="submit"
                                            >End Major</button>
                                        </form>
                                    @else
                                        <span class="small text-secondary">Offered in this draft</span>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <div class="term-program-detail">
                                <div class="term-program-copy">
                                    <span class="fw-semibold">{{ $course->name }}</span>
                                    @if ($course->pivot->ended_at !== null)
                                        <span class="small text-secondary d-block">
                                            Ended {{ \Illuminate\Support\Carbon::parse($course->pivot->ended_at)->format('M j, Y') }}
                                        </span>
                                    @elseif ($term->status === 'draft')
                                        <span class="small text-secondary d-block">Offered in this draft</span>
                                    @elseif ($term->status === 'archived')
                                        <span class="small text-secondary d-block">Included in archived batch</span>
                                    @endif
                                </div>
                                @if (
                                    $term->status === 'active'
                                    && $course->majors->isEmpty()
                                    && ($course->pivot->ended_at !== null || $term->activeCourses->count() > 1)
                                )
                                    <form
                                        action="{{ route(
                                            $course->pivot->ended_at === null
                                                ? 'super-admin.academic-terms.programs.end'
                                                : 'super-admin.academic-terms.programs.activate',
                                            ['academicTerm' => $term, 'course' => $course],
                                        ) }}"
                                        method="POST"
                                        data-confirm-title="{{ $course->pivot->ended_at === null ? 'End this program?' : 'Reactivate this program?' }}"
                                        data-confirm-text="This program has no majors, so only this program will be affected."
                                        data-confirm-button="{{ $course->pivot->ended_at === null ? 'End program' : 'Reactivate program' }}"
                                    >
                                        @csrf
                                        <button
                                            class="btn btn-sm {{ $course->pivot->ended_at === null ? 'btn-outline-danger' : 'btn-outline-success' }} term-action-button px-3"
                                            type="submit"
                                        >{{ $course->pivot->ended_at === null ? 'End Program' : 'Reactivate Program' }}</button>
                                    </form>
                                @endif
                            </div>
                            @endif
                        @endif
                    @endforeach
                </div>
                <div class="d-flex flex-wrap justify-content-end gap-2 border-top mt-3 pt-3">
                    @if ($term->status === 'active')
                        <form
                            action="{{ route('super-admin.academic-terms.archive', $term) }}"
                            method="POST"
                            data-confirm-title="End this college batch?"
                            data-confirm-text="All remaining active programs in this college batch will end. Student enrollment and learning history will be preserved."
                            data-confirm-button="End college batch"
                        >
                            @csrf
                            <button class="btn btn-sm btn-outline-danger term-action-button px-3" type="submit"                            >End College Batch</button>
                        </form>
                    @elseif ($term->status === 'draft')
                        @if ($blockedActivationYearsByTerm->has($term->id))
                            <span class="small text-secondary align-self-center" role="status">
                                @if ($blockedActivationYearsByTerm->get($term->id) === null)
                                    Fix the academic year before activating this batch.
                                @elseif ($blockedActivationYearsByTerm->get($term->id) === 'conflicting active years')
                                    End batches for conflicting academic years before activating this year.
                                @else
                                    End the {{ $blockedActivationYearsByTerm->get($term->id) }} batch before activating this year.
                                @endif
                            </span>
                        @else
                            <form action="{{ route('super-admin.academic-terms.activate', $term) }}" method="POST">
                                @csrf
                                <button class="btn btn-sm btn-success term-action-button px-3" type="submit">Activate</button>
                            </form>
                        @endif
                        <form action="{{ route('super-admin.academic-terms.archive', $term) }}" method="POST">
                            @csrf
                            <button class="btn btn-sm btn-outline-danger term-action-button px-3" type="submit">Archive</button>
                        </form>
                    @elseif (in_array((int) $term->id, $reopenableAcademicTermIds, true))
                        <form
                            action="{{ route('super-admin.academic-terms.reopen', $term) }}"
                            method="POST"
                            onsubmit="return confirm('Reopen this batch? Previously ended study sessions will remain closed.')"
                        >
                            @csrf
                            <button class="btn btn-sm btn-outline-primary term-action-button px-3" type="submit">Reopen batch</button>
                        </form>
                    @endif
                    @if ($term->status !== 'active')
                        <form
                            action="{{ route('super-admin.academic-terms.destroy', $term) }}"
                            method="POST"
                            onsubmit="return confirm('Permanently delete this batch and its student enrollment and program offering links? Learning or assessment activity will prevent deletion.')"
                        >
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger term-action-button px-3" type="submit">Delete batch</button>
                        </form>
                    @endif
                </div>
            </section>
        </template>
        @php
            $endedOfferings = $endedOfferingsByTerm->get($term->id, collect());
        @endphp
        @if ($term->status === 'active' && $endedOfferings->isNotEmpty())
            <template data-term-template="ended-{{ $term->id }}">
                <section aria-label="Ended offerings in {{ $term->department->name }}">
                    <h3 class="h6 fw-semibold">{{ $term->department->name }}</h3>
                    <p class="small text-secondary mb-3">
                        These programs and majors ended during this active academic batch. Reactivate an offering here to return it to the active list.
                    </p>
                    <div class="d-grid gap-2">
                        @foreach ($endedOfferings as $endedOffering)
                            @php
                                $course = $endedOffering['course'];
                                $major = $endedOffering['major'];
                            @endphp
                            <div class="term-program-detail">
                                <div class="term-program-copy">
                                    <span class="fw-semibold">
                                        {{ $course->name }}@if ($major !== null) — {{ $major->name }}@endif
                                    </span>
                                </div>
                                @if ($major !== null)
                                    <form
                                        action="{{ route('super-admin.academic-terms.majors.activate', ['academicTerm' => $term, 'course' => $course, 'major' => $major]) }}"
                                        method="POST"
                                        data-confirm-title="Reactivate this major?"
                                        data-confirm-text="Only {{ $major->name }} will be reactivated. Other majors in this program will remain unchanged."
                                        data-confirm-button="Reactivate major"
                                    >
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success term-action-button px-3" type="submit">Reactivate Major</button>
                                    </form>
                                @else
                                    <form
                                        action="{{ route('super-admin.academic-terms.programs.activate', ['academicTerm' => $term, 'course' => $course]) }}"
                                        method="POST"
                                        data-confirm-title="Reactivate this program?"
                                        data-confirm-text="This program has no majors, so only this program will be affected."
                                        data-confirm-button="Reactivate program"
                                    >
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success term-action-button px-3" type="submit">Reactivate Program</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </template>
        @endif
    @endforeach
</div>

<div class="modal fade term-details-modal" id="academic-term-details-modal" tabindex="-1" aria-labelledby="academic-term-details-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <p class="term-eyebrow mb-1">Academic batch</p>
                    <h2 class="h5 fw-bold mb-0" id="academic-term-details-title">Batch details</h2>
                </div>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close batch details"></button>
            </div>
            <div class="modal-body" id="academic-term-details-body"></div>
        </div>
    </div>
</div>

@if ($departments->isNotEmpty())
    <script>
        (() => {
            const form = document.getElementById('academic-term-form');
            const colleges = @json($setupColleges);
            const initialCollegeId = @json((string) $selectedDepartmentId);
            const oldAcademicYear = @json(old('academic_year'));
            const migrationPending = form.dataset.migrationPending === 'true';
            const departmentInput = document.getElementById('term-department-id');
            const academicYearSelect = document.getElementById('academic-year');
            const notice = document.getElementById('college-term-notice');
            const saveButton = document.getElementById('save-draft-term');
            const setupDescription = document.getElementById('term-setup-description');
            const submitLabel = saveButton.querySelector('[data-submit-label]');
            const collegeTabs = [...document.querySelectorAll('[data-college-tab]')];
            const collegePanels = [...document.querySelectorAll('[data-college-panel]')];
            const existingCourseIdsFor = (college, year) => new Set(
                (college.existingTermsByYear[year]?.course_ids ?? []).map(String),
            );
            const offeredMajorIdsFor = (college, year, programId) => new Set(
                (college.existingTermsByYear[year]?.major_ids_by_course?.[programId] ?? []).map(String),
            );
            const programHasUnofferedMajors = (college, year, program) => {
                if (!year || !existingCourseIdsFor(college, year).has(String(program.id))) {
                    return true;
                }

                const offeredMajorIds = offeredMajorIdsFor(college, year, program.id);
                return program.majors.some((major) => !offeredMajorIds.has(String(major.id)));
            };
            const availableProgramCountFor = (college, year) => {
                if (!year) {
                    return college.programs.length;
                }

                return college.programs.filter((program) => programHasUnofferedMajors(college, year, program)).length;
            };
            const configureMajorOptions = (programCheckbox) => {
                const entry = programCheckbox.closest('[data-program-entry]');
                const majorOptions = entry?.querySelector('[data-major-options]');
                if (!majorOptions) {
                    return;
                }

                const isExistingProgram = entry.dataset.programAlreadyInTerm === 'true';
                majorOptions.hidden = !isExistingProgram && !programCheckbox.checked;
                majorOptions.querySelectorAll('[data-major-checkbox]').forEach((majorCheckbox) => {
                    const isAlreadyOffered = majorCheckbox.dataset.majorAlreadyOffered === 'true';
                    const isProgramSelectable = programCheckbox.dataset.programSelectable === 'true';
                    majorCheckbox.disabled = isAlreadyOffered
                        || !isProgramSelectable
                        || (!isExistingProgram && !programCheckbox.checked);
                });
            };

            const renderCollege = (collegeId, restoreOldYear = false) => {
                const college = colleges[collegeId];
                if (!college) {
                    return;
                }

                const yearToRestore = restoreOldYear ? oldAcademicYear : academicYearSelect.value;
                departmentInput.value = collegeId;
                academicYearSelect.replaceChildren(new Option('Choose an academic year', ''));
                college.years.forEach((year) => {
                    academicYearSelect.add(new Option(year, year, false, yearToRestore === year));
                });
                const selectedYear = academicYearSelect.value;
                const availableCollegeIds = new Set();

                collegeTabs.forEach((tab) => {
                    const tabCollege = colleges[tab.dataset.collegeTab];
                    const availableCount = availableProgramCountFor(tabCollege, selectedYear);
                    const supportsYear = !selectedYear || tabCollege.years.includes(selectedYear);
                    const isAvailable = supportsYear && (!selectedYear || availableCount > 0);
                    const count = tab.querySelector('.term-college-count');

                    tab.hidden = !isAvailable;
                    if (count) {
                        count.textContent = String(availableCount);
                        count.setAttribute('aria-label', `${availableCount} available programs`);
                    }
                    if (isAvailable) {
                        availableCollegeIds.add(tab.dataset.collegeTab);
                    }
                });

                const selectedCollegeId = availableCollegeIds.has(collegeId)
                    ? collegeId
                    : (availableCollegeIds.values().next().value ?? null);
                const selectedCollege = selectedCollegeId === null ? college : colleges[selectedCollegeId];
                departmentInput.value = selectedCollegeId ?? collegeId;

                collegeTabs.forEach((tab) => {
                    tab.setAttribute('aria-pressed', tab.dataset.collegeTab === selectedCollegeId ? 'true' : 'false');
                });

                collegePanels.forEach((panel) => {
                    const isSelected = panel.dataset.collegePanel === selectedCollegeId;
                    const existingCourseIds = existingCourseIdsFor(selectedCollege, selectedYear);
                    const panelAvailableCount = availableProgramCountFor(selectedCollege, selectedYear);
                    panel.hidden = !isSelected;
                    panel.querySelectorAll('input[name="course_ids[]"]').forEach((input) => {
                        const alreadyInTerm = selectedYear !== '' && isSelected && existingCourseIds.has(input.value);
                        const entry = input.closest('[data-program-entry]');
                        const program = selectedCollege.programs.find((item) => String(item.id) === input.value);
                        const offeredMajorIds = program
                            ? offeredMajorIdsFor(selectedCollege, selectedYear, program.id)
                            : new Set();
                        const hasUnofferedMajors = program
                            ? program.majors.some((major) => !offeredMajorIds.has(String(major.id)))
                            : false;
                        const programIsComplete = alreadyInTerm && !hasUnofferedMajors;
                        if (entry) {
                            entry.hidden = programIsComplete;
                            entry.dataset.programAlreadyInTerm = String(alreadyInTerm);
                            const inTermLabel = entry.querySelector('[data-program-in-term]');
                            if (inTermLabel) {
                                inTermLabel.hidden = !alreadyInTerm;
                            }
                        }
                        input.dataset.programSelectable = String(isSelected);
                        input.disabled = !isSelected || alreadyInTerm;
                        if (alreadyInTerm) {
                            if (input.dataset.automaticallySelected !== 'true') {
                                input.dataset.checkedBeforeAutoSelect = String(input.checked);
                            }
                            input.checked = true;
                            input.dataset.automaticallySelected = 'true';
                        } else if (input.dataset.automaticallySelected === 'true') {
                            input.checked = input.dataset.checkedBeforeAutoSelect === 'true';
                            input.dataset.automaticallySelected = 'false';
                        }

                        entry?.querySelectorAll('[data-major-checkbox]').forEach((majorCheckbox) => {
                            const isAlreadyOffered = offeredMajorIds.has(majorCheckbox.value);
                            majorCheckbox.dataset.majorAlreadyOffered = String(isAlreadyOffered);
                            if (isAlreadyOffered) {
                                if (majorCheckbox.dataset.automaticallySelected !== 'true') {
                                    majorCheckbox.dataset.checkedBeforeAutoSelect = String(majorCheckbox.checked);
                                }
                                majorCheckbox.checked = true;
                                majorCheckbox.dataset.automaticallySelected = 'true';
                            } else if (majorCheckbox.dataset.automaticallySelected === 'true') {
                                majorCheckbox.checked = majorCheckbox.dataset.checkedBeforeAutoSelect === 'true';
                                majorCheckbox.dataset.automaticallySelected = 'false';
                            }
                            const label = majorCheckbox.closest('label');
                            const status = label?.querySelector('[data-major-in-term]');
                            if (status) {
                                status.hidden = !isAlreadyOffered;
                            }
                        });
                        configureMajorOptions(input);
                    });

                    const emptyState = panel.querySelector('[data-no-programs-available]');
                    if (emptyState) {
                        emptyState.hidden = !isSelected || panelAvailableCount > 0;
                    }
                });

                const existingTerm = selectedCollege.existingTermsByYear[selectedYear];
                if (existingTerm?.status === 'active') {
                    setupDescription.textContent = 'Selected programs and unoffered majors will be added to the active academic batch immediately.';
                    submitLabel.textContent = 'Add Programs or Majors to Active Batch';
                } else if (existingTerm) {
                    setupDescription.textContent = 'Selected programs and unoffered majors will be added to the existing draft batch.';
                    submitLabel.textContent = 'Add Programs or Majors to Draft';
                } else {
                    setupDescription.textContent = 'Start with a draft. Review its program offering before activation.';
                    submitLabel.textContent = 'Save Draft Batch';
                }

                const hasAvailableYear = selectedCollege.years.length > 0;
                const hasPrograms = selectedCollege.programs.length > 0;
                const hasAvailableCollege = availableCollegeIds.size > 0;
                if (selectedCollege.invalidYears.length > 0) {
                    const invalidValues = selectedCollege.invalidYears.map((term) => term.academic_year).join(', ');
                    notice.textContent = `Batch creation is paused. Review existing academic-year value(s): ${invalidValues}.`;
                } else if (!hasAvailableYear) {
                    notice.textContent = 'No academic years are available. Archive the current year to roll the available years forward.';
                } else if (!hasPrograms) {
                    notice.textContent = 'Add a program to this college before creating its batch.';
                } else if (selectedYear && !hasAvailableCollege) {
                    notice.textContent = 'No colleges have programs available to add for this academic year.';
                } else {
                    notice.textContent = '';
                }
                notice.hidden = notice.textContent === '';

                saveButton.disabled = migrationPending
                    || selectedCollege.invalidYears.length > 0
                    || !hasAvailableYear
                    || !hasPrograms
                    || (selectedYear !== '' && !hasAvailableCollege);
            };

            collegeTabs.forEach((tab) => {
                tab.addEventListener('click', () => renderCollege(tab.dataset.collegeTab));
            });
            academicYearSelect.addEventListener('change', () => renderCollege(departmentInput.value));
            form.addEventListener('reset', () => {
                window.setTimeout(() => renderCollege(initialCollegeId, true), 0);
            });
            form.querySelectorAll('[data-program-checkbox]').forEach((programCheckbox) => {
                programCheckbox.addEventListener('change', () => configureMajorOptions(programCheckbox));
            });
            form.querySelectorAll('[data-major-checkbox]').forEach((majorCheckbox) => {
                majorCheckbox.addEventListener('change', () => {
                    const majorOptions = majorCheckbox.closest('[data-major-options]');
                    if (majorOptions) {
                        const error = majorOptions.querySelector('[data-major-error]');
                        if (error) {
                            error.hidden = true;
                        }
                    }
                });
            });
            form.addEventListener('submit', (event) => {
                let firstInvalidInput = null;
                form.querySelectorAll('[data-program-checkbox]:checked').forEach((programCheckbox) => {
                    const entry = programCheckbox.closest('[data-program-entry]');
                    const majorOptions = entry?.querySelector('[data-major-options]');
                    if (!majorOptions || entry.hidden) {
                        return;
                    }

                    const hasSelectedMajor = majorOptions.querySelector('[data-major-checkbox]:checked:not(:disabled)') !== null;
                    const error = majorOptions.querySelector('[data-major-error]');
                    if (!hasSelectedMajor) {
                        error.textContent = entry.dataset.programAlreadyInTerm === 'true'
                            ? 'Select at least one unoffered major to add.'
                            : 'Select at least one major for this program.';
                        error.hidden = false;
                        firstInvalidInput = firstInvalidInput
                            || majorOptions.querySelector('[data-major-checkbox]:not(:disabled)')
                            || programCheckbox;
                    }
                });

                if (firstInvalidInput) {
                    event.preventDefault();
                    firstInvalidInput.focus();
                }
            });
            renderCollege(initialCollegeId, true);

            const termModalElement = document.getElementById('academic-term-details-modal');
            const termModalTitle = document.getElementById('academic-term-details-title');
            const termModalBody = document.getElementById('academic-term-details-body');
            const emptyFilterRow = document.getElementById('term-filter-empty');
            let termModal = null;
            let activeTermRow = null;
            const termRows = [...document.querySelectorAll('[data-term-row]')];

            const showTermDetails = (row) => {
                const template = [...document.querySelectorAll('template[data-term-template]')]
                    .find((item) => item.dataset.termTemplate === row.dataset.termTemplate);
                if (!template) {
                    return;
                }

                if (activeTermRow) {
                    activeTermRow.setAttribute('aria-expanded', 'false');
                }
                activeTermRow = row;
                row.setAttribute('aria-expanded', 'true');
                termModalTitle.textContent = row.dataset.termTitle;
                termModalBody.replaceChildren(template.content.cloneNode(true));
                termModal = bootstrap.Modal.getOrCreateInstance(termModalElement);
                termModal.show();
            };

            termRows.forEach((row) => {
                row.addEventListener('click', () => showTermDetails(row));
                row.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        showTermDetails(row);
                    }
                });
            });
            termModalElement.addEventListener('hidden.bs.modal', () => {
                if (activeTermRow) {
                    activeTermRow.setAttribute('aria-expanded', 'false');
                    activeTermRow.focus();
                    activeTermRow = null;
                }
            });
            document.querySelectorAll('[data-term-filter]').forEach((button) => {
                button.addEventListener('click', () => {
                    const filter = button.dataset.termFilter;
                    let visibleRows = 0;
                    termRows.forEach((row) => {
                        const isVisible = filter === 'all' || row.dataset.status === filter;
                        row.hidden = !isVisible;
                        visibleRows += isVisible ? 1 : 0;
                    });
                    emptyFilterRow.hidden = termRows.length === 0 || visibleRows > 0;

                    document.querySelectorAll('[data-term-filter]').forEach((filterButton) => {
                        const isActive = filterButton === button;
                        filterButton.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                        filterButton.classList.toggle('btn-dark', isActive);
                        filterButton.classList.toggle('btn-outline-secondary', !isActive);
                    });
                });
            });
        })();
    </script>
@endif
@endsection
