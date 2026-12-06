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
@endphp

<style>
    .academic-terms-page {
        --term-ink: #292331;
        --term-muted: #716b77;
        --term-accent: #71344f;
        --term-gold: #b98a46;
        --term-border: #ece7eb;
        color: var(--term-ink);
    }

    .term-hero {
        background:
            radial-gradient(ellipse at 92% 10%, rgba(185, 138, 70, .12), transparent 34%),
            linear-gradient(125deg, #fff 5%, #fbf8fa 100%);
        border: 1px solid var(--term-border);
        box-shadow: 0 16px 38px rgba(48, 30, 42, .07);
        overflow: hidden;
        position: relative;
    }

    .term-eyebrow {
        color: var(--term-accent);
        font-size: .75rem;
        font-weight: 800;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .term-hero-icon {
        align-items: center;
        background: rgba(113, 52, 79, .08);
        border: 1px solid rgba(113, 52, 79, .1);
        border-radius: 1.25rem;
        color: var(--term-accent);
        display: inline-flex;
        flex: 0 0 auto;
        font-size: 1.65rem;
        height: 3.75rem;
        justify-content: center;
        width: 3.75rem;
    }

    .term-stat-card,
    .term-form-card,
    .term-record-card {
        background: #fff;
        border: 1px solid var(--term-border);
        box-shadow: 0 8px 22px rgba(48, 30, 42, .045);
        transition: box-shadow .2s ease, transform .2s ease;
    }

    .term-stat-card {
        height: 100%;
    }

    .term-stat-icon {
        align-items: center;
        background: #f7f2f5;
        border-radius: .85rem;
        color: var(--term-accent);
        display: inline-flex;
        font-size: 1rem;
        height: 2.5rem;
        justify-content: center;
        width: 2.5rem;
    }

    .term-stat-value {
        font-size: 1.6rem;
        font-variant-numeric: tabular-nums;
        font-weight: 800;
        line-height: 1.1;
    }

    .term-section-heading {
        color: var(--term-ink);
        font-weight: 750;
        letter-spacing: -.02em;
    }

    .term-form-card:hover,
    .term-record-card:hover {
        box-shadow: 0 14px 30px rgba(48, 30, 42, .08);
        transform: translateY(-2px);
    }

    .term-form-card {
        border-top: 3px solid var(--term-gold);
    }

    .term-college-mark {
        align-items: center;
        background: #f8f3f5;
        border-radius: .75rem;
        color: var(--term-accent);
        display: inline-flex;
        flex: 0 0 auto;
        height: 2.5rem;
        justify-content: center;
        width: 2.5rem;
    }

    .term-program-list {
        display: grid;
        gap: .55rem;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
        max-height: 15rem;
        overflow-y: auto;
        padding: .15rem;
    }

    .term-program-option {
        align-items: flex-start;
        background: #fff;
        border: 1px solid var(--term-border);
        border-radius: .75rem;
        cursor: pointer;
        display: flex;
        gap: .65rem;
        margin: 0;
        min-height: 2.9rem;
        padding: .75rem;
        transition: background-color .18s ease, border-color .18s ease;
    }

    .term-program-option:hover,
    .term-program-option:focus-within {
        background: #fbf8fa;
        border-color: rgba(113, 52, 79, .35);
    }

    .term-program-option .form-check-input {
        flex: 0 0 auto;
        margin: .15rem 0 0;
    }

    .term-record-card {
        border-left: 3px solid #e8d8c0;
    }

    .term-status-active {
        border-left-color: #198754;
    }

    .term-status-archived {
        border-left-color: #9aa0a6;
    }

    .term-details {
        color: var(--term-muted);
        font-size: .875rem;
    }

    .term-program-chip {
        background: #f7f3f5;
        border: 1px solid #eee6eb;
        color: #594350;
        display: inline-flex;
        font-size: .78rem;
        font-weight: 600;
        padding: .35rem .65rem;
    }

    .term-action-button {
        min-height: 2.75rem;
        white-space: nowrap;
    }

    @media (max-width: 575.98px) {
        .term-hero-actions .btn {
            width: 100%;
        }

        .term-action-button {
            flex: 1 1 auto;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .term-stat-card,
        .term-form-card,
        .term-record-card,
        .term-program-option {
            transition: none;
        }

        .term-form-card:hover,
        .term-record-card:hover {
            transform: none;
        }
    }
</style>

<main class="academic-terms-page container py-4 py-lg-5">
    <header class="term-hero rounded-4 p-4 p-lg-5 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-4">
            <div class="d-flex align-items-start gap-3">
                <span class="term-hero-icon" aria-hidden="true">
                    <i class="bi bi-calendar2-week"></i>
                </span>
                <div>
                    <p class="term-eyebrow mb-2">Academic calendar</p>
                    <h1 class="display-6 fw-bold mb-2">Academic Terms</h1>
                    <p class="text-secondary mb-0" style="max-width: 42rem;">
                        Set up term dates and program offerings by college. Activating a term opens registration and moves the previous term into the archive.
                    </p>
                </div>
            </div>
            <nav class="term-hero-actions d-flex flex-column flex-sm-row gap-2" aria-label="Academic term actions">
                <a class="btn btn-primary px-4 py-2" href="#create-term">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    Set up a term
                </a>
                <a class="btn btn-outline-secondary px-4 py-2" href="#term-list">
                    <i class="bi bi-list-ul me-1" aria-hidden="true"></i>
                    Browse terms
                </a>
            </nav>
        </div>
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

    <section class="row g-3 mb-5" aria-label="Academic term summary">
        @foreach ([
            ['label' => 'All terms', 'value' => $termCounts['total'], 'icon' => 'bi-calendar3', 'tone' => 'text-dark'],
            ['label' => 'Active', 'value' => $termCounts['active'], 'icon' => 'bi-check-circle', 'tone' => 'text-success'],
            ['label' => 'Drafts', 'value' => $termCounts['draft'], 'icon' => 'bi-pencil-square', 'tone' => 'text-warning-emphasis'],
            ['label' => 'Archived', 'value' => $termCounts['archived'], 'icon' => 'bi-archive', 'tone' => 'text-secondary'],
        ] as $stat)
            <div class="col-6 col-xl-3">
                <article class="term-stat-card rounded-4 p-3 p-lg-4">
                    <div class="d-flex align-items-center gap-3">
                        <span class="term-stat-icon" aria-hidden="true"><i class="bi {{ $stat['icon'] }}"></i></span>
                        <div>
                            <p class="small text-secondary mb-1">{{ $stat['label'] }}</p>
                            <p class="term-stat-value {{ $stat['tone'] }} mb-0">{{ $stat['value'] }}</p>
                        </div>
                    </div>
                </article>
            </div>
        @endforeach
    </section>

    <section class="mb-5" id="create-term" aria-labelledby="create-term-heading">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-3">
            <div>
                <p class="term-eyebrow mb-1">Setup</p>
                <h2 class="h4 term-section-heading mb-1" id="create-term-heading">Create a term</h2>
                <p class="text-secondary small mb-0">Start with a draft. Review its program offering before activation.</p>
            </div>
            <span class="small text-secondary">{{ $departments->count() }} {{ \Illuminate\Support\Str::plural('college', $departments->count()) }}</span>
        </div>

        @if ($academicTermMigrationPending)
            <div class="alert alert-warning rounded-4" role="alert">
                Term creation is paused until the pending academic-term migration is completed. Existing records have not been changed.
            </div>
        @endif

        @forelse ($departments as $department)
            @php
                $availableAcademicYears = $availableAcademicYearsByDepartment->get($department->id, []);
                $configuredAcademicYears = $configuredAcademicYearsByDepartment->get($department->id, []);
                $invalidAcademicTerms = $invalidAcademicTermsByDepartment->get($department->id, []);
                $hasInvalidAcademicYears = $availableAcademicYears === null;
                $availableAcademicYears ??= [];
                $unconfiguredAcademicYears = array_diff($availableAcademicYears, $configuredAcademicYears);
            @endphp
            <form action="{{ route('super-admin.academic-terms.store') }}" method="POST" class="term-form-card rounded-4 mb-3">
                @csrf
                <input type="hidden" name="department_id" value="{{ $department->id }}">
                <div class="p-3 p-lg-4">
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <span class="term-college-mark" aria-hidden="true"><i class="bi bi-building"></i></span>
                        <div>
                            <h3 class="h6 fw-bold mb-1">{{ $department->name }}</h3>
                            <p class="small text-secondary mb-0">Choose the academic year, dates, and programs for this college.</p>
                        </div>
                    </div>

                    @if ($hasInvalidAcademicYears)
                        <div class="alert alert-warning small" role="alert">
                            <strong>Term creation is paused.</strong>
                            This college has existing term record(s) with unsupported academic-year value(s):
                            @foreach ($invalidAcademicTerms as $invalidAcademicTerm)
                                <code>{{ $invalidAcademicTerm['academic_year'] }}</code>@if (! $loop->last), @endif
                            @endforeach
                            Review these records before creating another term. Their data has not been changed.
                        </div>
                    @endif

                    <div class="row g-4">
                        <div class="col-lg-7">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label small fw-semibold" for="academic-year-{{ $department->id }}">Academic year</label>
                                    <select id="academic-year-{{ $department->id }}" name="academic_year" class="form-select" required>
                                        <option value="" disabled @selected(old('academic_year') === null)>Choose an academic year</option>
                                        @foreach ($availableAcademicYears as $academicYear)
                                            <option value="{{ $academicYear }}"
                                                @selected(old('academic_year') === $academicYear)
                                                @disabled(in_array($academicYear, $configuredAcademicYears, true))>
                                                {{ $academicYear }}{{ in_array($academicYear, $configuredAcademicYears, true) ? ' · Already configured' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold" for="starts-on-{{ $department->id }}">Starts on <span class="text-secondary fw-normal">(optional)</span></label>
                                    <input id="starts-on-{{ $department->id }}" type="date" name="starts_on" class="form-control" value="{{ old('starts_on') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold" for="ends-on-{{ $department->id }}">Ends on <span class="text-secondary fw-normal">(optional)</span></label>
                                    <input id="ends-on-{{ $department->id }}" type="date" name="ends_on" class="form-control" value="{{ old('ends_on') }}">
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <fieldset>
                                <legend class="form-label small fw-semibold mb-2">Programs offered</legend>
                                @if ($department->courses->isNotEmpty())
                                    <div class="term-program-list">
                                        @foreach ($department->courses as $course)
                                        <label class="term-program-option">
                                            <input class="form-check-input" type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((string) $course->id, (array) old('course_ids', []), true))>
                                            <span class="small fw-medium">{{ $course->name }}</span>
                                        </label>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="small text-secondary mb-0">Add a program to this college before creating its term.</p>
                                @endif
                            </fieldset>
                        </div>
                    </div>

                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 border-top mt-4 pt-3">
                        <p class="small text-secondary mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            @if ($academicTermMigrationPending)
                                Term creation is paused until the academic-term migration is completed.
                            @elseif ($hasInvalidAcademicYears)
                                Term creation is paused until existing academic-year values are reviewed.
                            @elseif ($unconfiguredAcademicYears === [])
                                Archive the current year to roll the available years forward.
                            @else
                                Draft terms do not open student registration.
                            @endif
                        </p>
                        <button class="btn btn-primary px-4 py-2" type="submit" @disabled($academicTermMigrationPending || $hasInvalidAcademicYears || $department->courses->isEmpty() || $unconfiguredAcademicYears === [])>
                            <i class="bi bi-save me-1" aria-hidden="true"></i>
                            Save draft term
                        </button>
                    </div>
                </div>
            </form>
        @empty
            <div class="alert alert-info rounded-4 mb-0">
                Create a college and at least one program before setting up academic terms.
            </div>
        @endforelse
    </section>

    <section id="term-list" aria-labelledby="term-list-heading">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-3">
            <div>
                <p class="term-eyebrow mb-1">Management</p>
                <h2 class="h4 term-section-heading mb-1" id="term-list-heading">Terms by college</h2>
                <p class="text-secondary small mb-0">Activate a draft when the offerings are ready, or archive a term to close it.</p>
            </div>
            <span class="small text-secondary">{{ $termCounts['total'] }} {{ \Illuminate\Support\Str::plural('term', $termCounts['total']) }}</span>
        </div>

        <div class="d-grid gap-3">
            @forelse ($terms as $term)
                <article class="term-record-card rounded-4 {{ $term->status === 'active' ? 'term-status-active' : ($term->status === 'archived' ? 'term-status-archived' : '') }}">
                    <div class="p-3 p-lg-4">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-4">
                            <div class="flex-grow-1">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <h3 class="h5 fw-bold mb-0">{{ $term->academic_year }}</h3>
                                    <span class="badge rounded-pill px-3 py-2 {{ $term->status === 'active' ? 'text-bg-success' : ($term->status === 'archived' ? 'text-bg-secondary' : 'text-bg-warning') }}">
                                        {{ ucfirst($term->status) }}
                                    </span>
                                </div>
                                <p class="text-secondary mb-3">
                                    <i class="bi bi-building me-1" aria-hidden="true"></i>
                                    {{ $term->department->name }}
                                </p>

                                <div class="d-flex flex-wrap gap-2 mb-3" aria-label="Programs offered">
                                    @forelse ($term->courses as $course)
                                        <span class="term-program-chip rounded-pill">{{ $course->name }}</span>
                                    @empty
                                        <span class="small text-secondary">No programs assigned</span>
                                    @endforelse
                                </div>

                                <div class="term-details d-flex flex-wrap gap-3">
                                    <span><i class="bi bi-calendar-event me-1" aria-hidden="true"></i>{{ $term->starts_on?->format('M j, Y') ?? 'Start date not set' }} – {{ $term->ends_on?->format('M j, Y') ?? 'End date not set' }}</span>
                                    <span><i class="bi bi-people me-1" aria-hidden="true"></i>{{ $term->enrollments_count }} student {{ \Illuminate\Support\Str::plural('enrollment', $term->enrollments_count) }}</span>
                                </div>
                            </div>

                            <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-start flex-wrap gap-2">
                                @if ($term->status !== 'archived')
                                    @if ($term->status !== 'active')
                                        <form action="{{ route('super-admin.academic-terms.activate', $term) }}" method="POST">
                                            @csrf
                                            <button class="btn btn-success term-action-button px-3" type="submit">
                                                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>
                                                Activate term
                                            </button>
                                        </form>
                                    @endif
                                    <form action="{{ route('super-admin.academic-terms.archive', $term) }}" method="POST">
                                        @csrf
                                        <button class="btn btn-outline-danger term-action-button px-3" type="submit">
                                            <i class="bi bi-archive me-1" aria-hidden="true"></i>
                                            Archive
                                        </button>
                                    </form>
                                @elseif (in_array((int) $term->id, $reopenableAcademicTermIds, true))
                                    <form
                                        action="{{ route('super-admin.academic-terms.reopen', $term) }}"
                                        method="POST"
                                        onsubmit="return confirm('Reopen this term? Previously ended study sessions will remain closed.')"
                                    >
                                        @csrf
                                        <button class="btn btn-outline-primary term-action-button px-3" type="submit">
                                            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>
                                            Reopen term
                                        </button>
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
                                        <button class="btn btn-outline-danger term-action-button px-3" type="submit">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i>
                                            Delete term
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @empty
                <div class="term-record-card rounded-4 text-center py-5 px-3">
                    <span class="term-hero-icon mb-3" aria-hidden="true"><i class="bi bi-calendar-plus"></i></span>
                    <h3 class="h5 fw-bold">No academic terms yet</h3>
                    <p class="text-secondary mb-3">Create a draft above to begin offering programs for a term.</p>
                    <a class="btn btn-primary px-4" href="#create-term">Create your first term</a>
                </div>
            @endforelse
        </div>
    </section>
</main>
@endsection
