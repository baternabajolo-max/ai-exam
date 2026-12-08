@extends('layouts.app')

@section('title', 'Academic Terms')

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
    $selectedConfiguredAcademicYears = $selectedDepartmentId === null
        ? []
        : $configuredAcademicYearsByDepartment->get($selectedDepartmentId, []);
    $setupColleges = $departments->mapWithKeys(function ($department) use (
        $availableAcademicYearsByDepartment,
        $configuredAcademicYearsByDepartment,
        $invalidAcademicTermsByDepartment,
    ): array {
        return [$department->id => [
            'name' => $department->name,
            'years' => array_values($availableAcademicYearsByDepartment->get($department->id) ?? []),
            'configuredYears' => array_values($configuredAcademicYearsByDepartment->get($department->id, [])),
            'invalidYears' => array_values($invalidAcademicTermsByDepartment->get($department->id, [])),
            'programs' => $department->courses
                ->unique(fn ($course): string => \Illuminate\Support\Str::lower(trim($course->name)))
                ->map(fn ($course): array => ['id' => $course->id, 'name' => $course->name])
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
        flex-wrap: wrap;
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

    .term-action-button {
        min-height: 2.5rem;
        white-space: nowrap;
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
            <h1 class="h2 fw-bold mb-2">Academic Terms</h1>
            <p class="text-secondary mb-0" style="max-width: 42rem;">
                Manage academic-year dates and program offerings across your colleges.
            </p>
        </div>
        <nav class="term-hero-actions d-flex flex-column flex-sm-row gap-2" aria-label="Academic term actions">
            <a class="btn btn-primary px-4 py-2" href="#create-term">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                Create Term
            </a>
            <a class="btn btn-outline-secondary px-4 py-2" href="#term-list">
                <i class="bi bi-list-ul me-1" aria-hidden="true"></i>
                Browse Terms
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
            <p class="fw-semibold mb-1"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i> The term action could not be completed.</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="row g-3 mb-4" aria-label="Academic term summary">
        @foreach ([
            ['label' => 'All Terms', 'value' => $termCounts['total'], 'helper' => 'Across all colleges', 'tone' => 'text-dark'],
            ['label' => 'Active', 'value' => $termCounts['active'], 'helper' => 'Currently in use', 'tone' => 'text-success'],
            ['label' => 'Drafts', 'value' => $termCounts['draft'], 'helper' => 'Awaiting activation', 'tone' => 'text-warning-emphasis'],
            ['label' => 'Archived', 'value' => $termCounts['archived'], 'helper' => 'Completed terms', 'tone' => 'text-secondary'],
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
                Term creation is paused until the pending academic-term migration is completed. Existing records have not been changed.
            </div>
        @endif

        @if ($departments->isEmpty())
            <div class="term-surface rounded-4 p-4 text-secondary">
                <p class="term-eyebrow mb-1">Term Setup &amp; Program Offerings</p>
                <h2 class="h4 term-section-heading mb-2" id="create-term-heading">Set Up New Academic Term</h2>
                Create or restore a college and add at least one program before setting up academic terms.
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
                        <p class="term-eyebrow mb-1">Term Setup &amp; Program Offerings</p>
                        <h2 class="h4 term-section-heading mb-1" id="create-term-heading">Set Up New Academic Term</h2>
                        <p class="small text-secondary mb-0">Start with a draft. Review its program offering before activation.</p>
                    </div>

                    <section aria-labelledby="shared-period-heading">
                        <div class="mb-3">
                            <h3 class="h6 fw-bold mb-1" id="shared-period-heading">Shared Term Period</h3>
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
                                            @disabled(in_array($academicYear, $selectedConfiguredAcademicYears, true))
                                        >
                                            {{ $academicYear }}{{ in_array($academicYear, $selectedConfiguredAcademicYears, true) ? ' · Already configured' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="starts-on">Starts On</label>
                                <input id="starts-on" type="date" name="starts_on" class="form-control term-tabular" value="{{ old('starts_on') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold" for="ends-on">Ends On</label>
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
                                        <span class="term-college-count" aria-label="{{ count($setupColleges[$department->id]['programs']) }} programs">
                                            {{ count($setupColleges[$department->id]['programs']) }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>

                            <div class="term-toolbar-actions">
                                <button class="btn btn-primary px-3" id="save-draft-term" type="submit">
                                    <i class="bi bi-save me-1" aria-hidden="true"></i>
                                    Save Draft Term
                                </button>
                                <button class="btn btn-outline-secondary px-3" type="reset">Cancel</button>
                            </div>
                        </div>

                        <p class="small text-secondary mb-2" id="college-term-notice" role="status" aria-live="polite" hidden></p>

                        @foreach ($departments as $department)
                            @php
                                $selectedCourseIds = (array) old('course_ids', []);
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
                                            <label class="term-program-option">
                                                <input
                                                    class="form-check-input"
                                                    type="checkbox"
                                                    name="course_ids[]"
                                                    value="{{ $course->id }}"
                                                    @checked(in_array((string) $course->id, $selectedCourseIds, true))
                                                    @disabled(! $isSelectedDepartment)
                                                >
                                                <span class="small fw-medium">{{ $course->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="small text-secondary mb-0">Add a program to this college before creating its term.</p>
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
                <h2 class="h4 term-section-heading mb-1" id="term-list-heading">Configured Terms</h2>
                <p class="text-secondary small mb-0">Review dates, college offerings, and term status.</p>
            </div>
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filter terms by status">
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
                            <th scope="col">Term &amp; Academic Year</th>
                            <th scope="col">Duration</th>
                            <th scope="col">Colleges Configured</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="academic-terms-table">
                        @forelse ($terms as $term)
                            @php
                                $uniqueTermPrograms = $term->courses->unique(
                                    fn ($course): string => \Illuminate\Support\Str::lower(trim($course->name)),
                                );
                            @endphp
                            <tr data-term-row data-status="{{ $term->status }}">
                                <td>
                                    <span class="fw-semibold d-block">{{ $term->academic_year }}</span>
                                    <span class="small text-secondary">Academic year</span>
                                </td>
                                <td class="term-tabular">
                                    <span class="d-block">{{ $term->starts_on?->format('M j, Y') ?? 'Not set' }}</span>
                                    <span class="small text-secondary">to {{ $term->ends_on?->format('M j, Y') ?? 'Not set' }}</span>
                                </td>
                                <td>
                                    <span class="fw-medium d-block">{{ $term->department->name }}</span>
                                    <span class="small text-secondary">{{ $uniqueTermPrograms->count() }} {{ \Illuminate\Support\Str::plural('program', $uniqueTermPrograms->count()) }}</span>
                                </td>
                                <td>
                                    <span class="badge rounded-pill term-status-badge px-3 py-2 {{ $term->status === 'active' ? 'text-bg-success' : ($term->status === 'archived' ? 'text-bg-secondary' : 'text-bg-warning') }}">
                                        {{ ucfirst($term->status) }}
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex justify-content-end flex-wrap gap-2">
                                        @if ($term->status !== 'archived')
                                            @if ($term->status !== 'active')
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
                                                onsubmit="return confirm('Reopen this term? Previously ended study sessions will remain closed.')"
                                            >
                                                @csrf
                                                <button class="btn btn-sm btn-outline-primary term-action-button px-3" type="submit">Reopen term</button>
                                            </form>
                                        @endif
                                        @if ($term->status !== 'active')
                                            <form
                                                action="{{ route('super-admin.academic-terms.destroy', $term) }}"
                                                method="POST"
                                                onsubmit="return confirm('Permanently delete this term and its student enrollment and program offering links? Learning or assessment activity will prevent deletion.')"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger term-action-button px-3" type="submit">Delete term</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="py-5 text-center" colspan="5">
                                    <span class="fw-semibold d-block mb-1">No academic terms yet</span>
                                    <span class="small text-secondary">Create a draft above to begin offering programs for a term.</span>
                                </td>
                            </tr>
                        @endforelse
                        <tr id="term-filter-empty" hidden>
                            <td class="py-5 text-center text-secondary" colspan="5">No terms match this status filter.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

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
            const collegeTabs = [...document.querySelectorAll('[data-college-tab]')];
            const collegePanels = [...document.querySelectorAll('[data-college-panel]')];

            const renderCollege = (collegeId, restoreOldYear = false) => {
                const college = colleges[collegeId];
                if (!college) {
                    return;
                }

                const yearToRestore = restoreOldYear ? oldAcademicYear : academicYearSelect.value;
                departmentInput.value = collegeId;
                academicYearSelect.replaceChildren(new Option('Choose an academic year', ''));
                college.years.forEach((year) => {
                    const configured = college.configuredYears.includes(year);
                    academicYearSelect.add(new Option(
                        configured ? `${year} · Already configured` : year,
                        year,
                        false,
                        yearToRestore === year && !configured,
                    ));
                    academicYearSelect.options[academicYearSelect.options.length - 1].disabled = configured;
                });

                collegeTabs.forEach((tab) => {
                    tab.setAttribute('aria-pressed', tab.dataset.collegeTab === collegeId ? 'true' : 'false');
                });
                collegePanels.forEach((panel) => {
                    const isSelected = panel.dataset.collegePanel === collegeId;
                    panel.hidden = !isSelected;
                    panel.querySelectorAll('input[name="course_ids[]"]').forEach((input) => {
                        input.disabled = !isSelected;
                    });
                });

                const hasAvailableYear = college.years.some((year) => !college.configuredYears.includes(year));
                const hasPrograms = college.programs.length > 0;
                if (college.invalidYears.length > 0) {
                    const invalidValues = college.invalidYears.map((term) => term.academic_year).join(', ');
                    notice.textContent = `Term creation is paused. Review existing academic-year value(s): ${invalidValues}.`;
                } else if (!hasAvailableYear) {
                    notice.textContent = 'No academic years are available. Archive the current year to roll the available years forward.';
                } else if (!hasPrograms) {
                    notice.textContent = 'Add a program to this college before creating its term.';
                } else {
                    notice.textContent = '';
                }
                notice.hidden = notice.textContent === '';

                saveButton.disabled = migrationPending || college.invalidYears.length > 0 || !hasAvailableYear || !hasPrograms;
            };

            collegeTabs.forEach((tab) => {
                tab.addEventListener('click', () => renderCollege(tab.dataset.collegeTab));
            });
            form.addEventListener('reset', () => {
                window.setTimeout(() => renderCollege(initialCollegeId, true), 0);
            });
            renderCollege(initialCollegeId, true);

            const termRows = [...document.querySelectorAll('[data-term-row]')];
            const emptyFilterRow = document.getElementById('term-filter-empty');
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
