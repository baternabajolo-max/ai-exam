@extends('layouts.app')

@section('content')
<style>
    .module-review-page { --module-burgundy-dark:#2c070e; --module-burgundy:#701b2b; --module-rose:#8a2c3d; }
    .module-review-hero {
        background: radial-gradient(circle at 90% 15%, rgb(255 255 255 / 13%) 0 5rem, transparent 5.1rem),
            linear-gradient(125deg, var(--module-burgundy-dark) 0%, var(--module-burgundy) 58%, var(--module-rose) 100%);
        border-radius: 1.25rem; color:#fff; padding:clamp(1.25rem,3vw,2rem);
        box-shadow:0 1rem 2rem rgb(74 14 23 / 16%);
    }
    .module-review-filter { max-width:100%; width:24rem; }
    .module-review-filters { display:flex; flex-wrap:wrap; gap:.5rem; }
    .module-review-archive-toggle {
        align-items:center; border-color:rgb(255 255 255 / 55%); color:#fff;
        display:inline-flex; gap:.5rem; min-height:2.75rem; white-space:nowrap;
    }
    .module-review-archive-toggle:hover,
    .module-review-archive-toggle:focus-visible {
        background:#fff; border-color:#fff; color:var(--module-burgundy-dark);
    }
    .module-review-card {
        border:1px solid #e2e8f0; border-radius:1rem; background:#fff;
        box-shadow:0 .75rem 1.75rem rgb(15 23 42 / 7%);
        transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .module-review-card:hover { transform:translateY(-3px); border-color:#f1dce0; box-shadow:0 1rem 2.25rem rgb(15 23 42 / 12%); }
    .module-review-card__image { height:9rem; background:#fbf3f5; overflow:hidden; position:relative; border-radius:1rem 1rem 0 0; }
    .module-review-card__image img { width:100%; height:100%; object-fit:cover; }
    .module-review-card--archived { overflow:hidden; }
    .module-review-card--archived .module-review-card__image {
        background:linear-gradient(135deg,#f7e9ec 0%,#f2e8df 100%);
    }
    .module-review-card--archived .module-review-card__image::after {
        background:linear-gradient(180deg,rgba(44,7,14,.2),transparent 55%,rgba(44,7,14,.14));
        content:''; inset:0; pointer-events:none; position:absolute;
    }
    .module-review-card--archived .module-review-card__image img { filter:saturate(.72); }
    .module-review-card__archive-status {
        align-items:center; background:rgba(255,255,255,.94); border:1px solid rgba(255,255,255,.8);
        border-radius:999px; color:var(--module-burgundy); display:inline-flex; gap:.4rem;
        left:.75rem; padding:.35rem .7rem; position:absolute; top:.75rem; z-index:1;
        font-size:.72rem; font-weight:700; letter-spacing:.02em;
    }
    .module-review-card__archive-status i { font-size:.8rem; }
    .module-review-card__archive-meta {
        align-items:center; border-top:1px solid #f1e7e9; display:flex; flex-wrap:wrap;
        gap:.5rem; justify-content:space-between; margin-top:1rem; padding-top:.85rem;
    }
    .module-review-card__archive-year {
        align-items:center; background:#f8ecee; border-radius:999px; color:#701b2b;
        display:inline-flex; font-size:.75rem; font-variant-numeric:tabular-nums;
        font-weight:700; gap:.4rem; padding:.35rem .65rem;
    }
    .module-review-card__archive-date { color:#64748b; font-size:.75rem; }
    .module-review-archive-note {
        align-items:center; background:linear-gradient(115deg,#fff 0%,#fffafb 100%);
        border:1px solid #f0dfe2; border-left:4px solid var(--module-burgundy);
        border-radius:.85rem; box-shadow:0 .35rem 1rem rgba(74,14,23,.04);
        display:flex; gap:.75rem; min-height:3.25rem; padding:.65rem .9rem;
    }
    .module-review-archive-note__icon {
        align-items:center; background:#f8ecee; border-radius:.65rem; color:var(--module-burgundy);
        display:inline-flex; flex:0 0 2.25rem; height:2.25rem; justify-content:center;
    }
    .module-review-archive-note small { color:#64748b; display:block; line-height:1.35; }
    .module-review-kpi { border:1px solid #e2e8f0; border-radius:1rem; background:#fff; padding:1rem 1.25rem; }
    .module-review-kpi strong { font-size:1.5rem; font-variant-numeric:tabular-nums; }
    html[data-bs-theme="dark"] .module-review-card, html[data-bs-theme="dark"] .module-review-kpi { background:#1e293b; border-color:#334155; }
</style>

<main class="container module-review-page pb-5">
    <header class="module-review-hero d-flex flex-wrap justify-content-between align-items-center gap-4 mb-4">
        <div>
            <div class="text-uppercase small fw-bold text-warning mb-2">Learning content review</div>
            <h1 class="h2 fw-bold mb-2">{{ $archiveView ? 'Archived Modules' : 'Faculty Modules' }}</h1>
            <p class="text-white-50 mb-0">
                {{ $archiveView ? 'Review archived modules by college, program, and academic year.' : 'Review uploaded modules and topics across colleges and programs.' }}
            </p>
        </div>
        <a
            class="btn btn-outline-light rounded-pill px-3 module-review-archive-toggle"
            href="{{ route('super-admin.modules.index', array_filter([
                'department_id' => $selectedDepartmentId,
                'program_scope' => $selectedProgramScope,
                'archive' => $archiveView ? null : 1,
            ])) }}"
            aria-label="{{ $archiveView ? 'Return to current modules' : 'View archived modules' }}"
        >
            <i class="bi {{ $archiveView ? 'bi-arrow-left' : 'bi-archive' }}" aria-hidden="true"></i>
            <span>{{ $archiveView ? 'Current modules' : 'Archived modules' }}</span>
        </a>
    </header>

    @unless ($archiveView)
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-4">
                <div class="module-review-kpi">
                    <span class="text-secondary small fw-bold text-uppercase">Modules</span>
                    <strong class="d-block mt-1">{{ $modules->count() }}</strong>
                </div>
            </div>
            <div class="col-sm-6 col-xl-4">
                <div class="module-review-kpi">
                    <span class="text-secondary small fw-bold text-uppercase">Topics in program</span>
                    <strong class="d-block mt-1">{{ $topicCount }}</strong>
                </div>
            </div>
            <div class="col-sm-6 col-xl-4">
                <div class="module-review-kpi">
                    <span class="text-secondary small fw-bold text-uppercase">Need revision</span>
                    <strong class="d-block mt-1 text-warning">{{ $flaggedTopicCount }}</strong>
                </div>
            </div>
        </div>
    @endunless

    @if ($archiveView)
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div class="module-review-archive-note">
                <span class="module-review-archive-note__icon" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
                <div>
                    <span class="small fw-bold text-dark">Archived content</span>
                    <small>Student learning history remains preserved.</small>
                </div>
            </div>
            <button
                type="button"
                class="btn btn-outline-primary rounded-3 d-inline-flex align-items-center gap-2"
                data-bs-toggle="modal"
                data-bs-target="#archivedModuleFilterModal"
                aria-label="Filter archived modules by college, program, and academic year"
                aria-controls="archivedModuleFilterModal"
            >
                <i class="bi bi-funnel" aria-hidden="true"></i>
                <span>Filters</span>
            </button>
        </div>

        <div class="modal fade" id="archivedModuleFilterModal" tabindex="-1" aria-labelledby="archived-module-filter-heading" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg rounded-4">
                    <form method="GET" action="{{ route('super-admin.modules.index') }}">
                        <input type="hidden" name="archive" value="1">
                        <div class="modal-header">
                            <div>
                                <span class="text-uppercase small fw-bold text-primary">Refine your results</span>
                                <h2 class="modal-title h5 fw-bold mt-1 mb-0" id="archived-module-filter-heading">Filter archived modules</h2>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close filters"></button>
                        </div>
                        <div class="modal-body d-grid gap-3">
                            <div>
                                <label class="form-label fw-semibold" for="archived-module-college-filter">College</label>
                                <select id="archived-module-college-filter" name="department_id" class="form-select">
                                    <option value="">All colleges</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected((string) $selectedDepartmentId === (string) $department->id)>
                                            {{ $department->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label fw-semibold" for="archived-module-program-filter">Program</label>
                                <select
                                    id="archived-module-program-filter"
                                    name="program_scope"
                                    class="form-select"
                                    data-selected-value="{{ $selectedProgramScope }}"
                                    @disabled($selectedDepartmentId === null)
                                >
                                    @if ($selectedDepartmentId === null)
                                        <option value="">Select a college first</option>
                                    @else
                                        <option value="">All programs</option>
                                        @foreach ($programOptions as $programOption)
                                            <option value="{{ $programOption['value'] }}" @selected($selectedProgramScope === $programOption['value'])>
                                                {{ $programOption['label'] }}
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="form-label fw-semibold" for="archived-module-year-filter">Academic year</label>
                                <select id="archived-module-year-filter" name="academic_year" class="form-select">
                                    <option value="" @selected($selectedAcademicYear === null)>All academic years</option>
                                    @foreach ($academicYears as $academicYear)
                                        <option value="{{ $academicYear }}" @selected($selectedAcademicYear === $academicYear)>
                                            {{ $academicYear }}
                                        </option>
                                    @endforeach
                                    @if ($hasLegacyArchivedModules)
                                        <option value="legacy" @selected($selectedAcademicYear === 'legacy')>Legacy / no academic year</option>
                                    @endif
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <a class="btn btn-link text-secondary text-decoration-none me-auto" href="{{ route('super-admin.modules.index', ['archive' => 1]) }}">
                                Clear filters
                            </a>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Apply filters</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const collegeFilter = document.getElementById('archived-module-college-filter');
                const programFilter = document.getElementById('archived-module-program-filter');
                const allProgramOptions = {{ \Illuminate\Support\Js::from($allProgramOptions) }};

                function updateProgramOptions(selectedProgramScope) {
                    const selectedDepartmentId = collegeFilter.value;
                    programFilter.replaceChildren();

                    const allProgramsOption = document.createElement('option');
                    allProgramsOption.value = '';
                    allProgramsOption.textContent = selectedDepartmentId ? 'All programs' : 'Select a college first';
                    programFilter.append(allProgramsOption);
                    programFilter.disabled = !selectedDepartmentId;

                    if (!selectedDepartmentId) {
                        return;
                    }

                    allProgramOptions
                        .filter((option) => String(option.department_id) === selectedDepartmentId)
                        .forEach((option) => {
                            const programOption = document.createElement('option');
                            programOption.value = option.value;
                            programOption.textContent = option.label;
                            programFilter.append(programOption);
                        });

                    programFilter.value = selectedProgramScope || '';
                }

                collegeFilter.addEventListener('change', function () {
                    updateProgramOptions('');
                });
                updateProgramOptions(programFilter.dataset.selectedValue);
            });
        </script>
    @else
        <form method="GET" action="{{ route('super-admin.modules.index') }}" class="module-review-filters mb-4">
            <label class="visually-hidden" for="module-college-filter">College</label>
            <select
                id="module-college-filter"
                name="department_id"
                class="form-select module-review-filter"
                onchange="this.form.elements.program_scope.value=''; this.form.requestSubmit()"
            >
                <option value="">All colleges</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) $selectedDepartmentId === (string) $department->id)>
                        {{ $department->name }}
                    </option>
                @endforeach
            </select>
            <label class="visually-hidden" for="module-program-scope-filter">Program or major</label>
            <select
                id="module-program-scope-filter"
                name="program_scope"
                class="form-select module-review-filter"
                @disabled($selectedDepartmentId === null)
                onchange="this.form.requestSubmit()"
            >
                @if ($selectedDepartmentId === null)
                    <option value="">Choose a college first</option>
                @else
                    <option value="" @selected($selectedProgramScope === null)>All programs</option>
                    @foreach ($programOptions as $programOption)
                        <option
                            value="{{ $programOption['value'] }}"
                            data-course-id="{{ $programOption['course_id'] }}"
                            @selected($selectedProgramScope === $programOption['value'])
                        >
                            {{ $programOption['label'] }}
                        </option>
                    @endforeach
                @endif
            </select>
            <noscript><button class="btn btn-primary" type="submit">Apply filters</button></noscript>
        </form>
    @endif

    <div class="row g-4">
        @forelse($modules as $module)
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('super-admin.modules.show', $module) }}" class="text-decoration-none text-reset">
                    <article class="module-review-card h-100{{ $archiveView ? ' module-review-card--archived' : '' }}">
                        <div class="module-review-card__image">
                            @if($module->logo_path)
                                <img src="{{ asset('storage/'.$module->logo_path) }}" alt="{{ $module->title }}">
                            @else
                                <div class="h-100 d-flex align-items-center justify-content-center text-primary">
                                    <i class="bi bi-journal-bookmark fs-1"></i>
                                </div>
                            @endif
                            @if ($archiveView)
                                <span class="module-review-card__archive-status">
                                    <i class="bi bi-archive-fill" aria-hidden="true"></i>
                                    Archived
                                </span>
                            @endif
                        </div>
                        <div class="p-4">
                            <h2 class="h5 fw-bold mb-2">{{ $module->title }}</h2>
                            <p class="text-secondary small mb-3">{{ $module->description ?: 'No description provided.' }}</p>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="badge text-bg-light border">{{ $module->department->name ?? 'Unknown college' }}</span>
                                <span class="badge text-bg-primary">{{ $module->course->name ?? 'Unknown program' }}</span>
                                @if ($module->major)
                                    <span class="badge text-bg-info">Major: {{ $module->major->name }}</span>
                                @endif
                            </div>
                            @if ($archiveView)
                                <div class="module-review-card__archive-meta">
                                    <span class="module-review-card__archive-year">
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                        {{ $module->academicTerm?->academic_year ?? 'Legacy / no academic year' }}
                                    </span>
                                    <span class="module-review-card__archive-date">
                                        @if ($module->archived_at)
                                            Archived <time datetime="{{ $module->archived_at->toDateString() }}">{{ $module->archived_at->format('M j, Y') }}</time>
                                        @else
                                            Archive date unavailable
                                        @endif
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-3">
                                    <span class="text-secondary small">{{ $module->subtopics_count }} topics</span>
                                    <span class="fw-semibold small text-primary">Review history <i class="bi bi-arrow-right ms-1"></i></span>
                                </div>
                            @else
                                <div class="d-flex justify-content-between align-items-center border-top pt-3">
                                    <span class="text-secondary small">{{ $module->subtopics_count }} topics</span>
                                    <span class="fw-semibold small">View module <i class="bi bi-arrow-right ms-1"></i></span>
                                </div>
                            @endif
                        </div>
                    </article>
                </a>
            </div>
        @empty
            <div class="col-12">
                <div class="module-review-card text-center p-5">
                    <i class="bi bi-journal-x fs-1 text-secondary"></i>
                    <h2 class="h5 fw-bold mt-3 mb-1">No modules found</h2>
                    <p class="text-secondary mb-0">Choose a college, program, or academic year, or broaden the filters.</p>
                </div>
            </div>
        @endforelse
    </div>
</main>
@endsection
