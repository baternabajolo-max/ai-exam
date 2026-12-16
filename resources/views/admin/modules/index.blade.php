@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin/admin.css') }}">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
@endpush

@section('content')
<link rel="stylesheet" href="{{ asset('css/admin/modules/index.css') }}">

<style>
    /* ==========================================================
       LUXURY BURGUNDY & GOLD THEME (MATCHING LEMU LOGO)
    ========================================================== */
    :root {
        --lemu-burgundy: #4a0e17;
        --lemu-burgundy-dark: #2c070e;
        --lemu-gold: #eab308;
        --lemu-gold-light: #fef08a;
        --lemu-gold-gradient: linear-gradient(135deg, #fef08a 0%, #eab308 50%, #ca8a04 100%);
    }

    /* Staggered entrance */
    @keyframes luxuryFadeUp {
        0% { opacity: 0; transform: translateY(20px) scale(0.98); }
        100% { opacity: 1; transform: translateY(0) scale(1); }
    }

    .animate-entrance {
        animation: luxuryFadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    .module-term-toolbar {
        align-items: flex-end;
        display: flex;
        flex-wrap: wrap;
        gap: .75rem 1.25rem;
        margin-bottom: 1.5rem;
    }

    .module-term-filter {
        flex: 0 1 20rem;
        max-width: 100%;
    }

    .module-term-trigger {
        align-items: center;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: .625rem;
        color: #1e293b;
        display: flex;
        font-weight: 600;
        gap: .75rem;
        justify-content: space-between;
        min-height: 2.75rem;
        padding: .625rem .875rem;
        text-align: left;
        transition: border-color .18s ease, box-shadow .18s ease;
    }

    .module-term-trigger:hover {
        background: #ffffff;
        border-color: #94a3b8;
        color: #1e293b;
    }

    .module-term-trigger:focus-visible {
        border-color: var(--lemu-burgundy);
        box-shadow: 0 0 0 .2rem rgba(74, 14, 23, .15);
        outline: 0;
    }

    .module-term-trigger[aria-expanded="true"] .module-term-chevron {
        transform: rotate(180deg);
    }

    .module-term-chevron {
        color: #64748b;
        transition: transform .18s ease;
    }

    .module-term-dropdown {
        border: 1px solid #e2e8f0;
        border-radius: .75rem;
        margin-top: .375rem !important;
        min-width: 100%;
        padding: .375rem;
    }

    .module-term-dropdown .dropdown-item {
        border-radius: .5rem;
        margin: .125rem 0;
        padding: .625rem .75rem;
    }

    .module-term-dropdown .dropdown-item:not(.active):hover,
    .module-term-dropdown .dropdown-item:not(.active):focus {
        background: #f8ecee;
        color: var(--lemu-burgundy);
    }

    .module-term-dropdown .dropdown-item.active {
        background: var(--lemu-burgundy);
        color: #ffffff;
    }

    .module-archive-toggle {
        align-items: center;
        background: var(--lemu-burgundy);
        border: 1px solid rgba(234, 179, 8, .45);
        border-radius: 50%;
        bottom: 1.5rem;
        box-shadow: 0 .5rem 1.25rem rgba(44, 7, 14, .25);
        color: #fef08a;
        display: inline-flex;
        font-size: 1.15rem;
        height: 3.25rem;
        justify-content: center;
        position: fixed;
        right: 1.5rem;
        text-decoration: none;
        transition: background-color .18s ease, box-shadow .18s ease, transform .18s ease;
        width: 3.25rem;
        z-index: 1030;
    }

    .module-archive-toggle:hover {
        background: var(--lemu-burgundy-dark);
        box-shadow: 0 .75rem 1.5rem rgba(44, 7, 14, .3);
        color: #ffffff;
        transform: translateY(-2px);
    }

    .module-archive-toggle:focus-visible {
        box-shadow: 0 0 0 .2rem rgba(74, 14, 23, .2), 0 .5rem 1.25rem rgba(44, 7, 14, .25);
        outline: 0;
    }

    .module-card-menu-toggle {
        align-items: center;
        background: rgba(255, 255, 255, .96);
        border: 1px solid #e2e8f0;
        border-radius: 50%;
        color: #475569;
        display: inline-flex;
        height: 2.75rem;
        justify-content: center;
        padding: 0;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
        width: 2.75rem;
    }

    .module-card-menu-toggle:hover,
    .module-card-menu-toggle:focus-visible {
        background: #ffffff;
        border-color: #cbd5e1;
        color: var(--lemu-burgundy);
    }

    .module-card-menu {
        border: 1px solid #e2e8f0;
        border-radius: .75rem;
        min-width: 13rem;
        padding: .375rem;
    }

    .module-card-menu .dropdown-item {
        align-items: center;
        border-radius: .5rem;
        display: flex;
        gap: .625rem;
        padding: .625rem .75rem;
    }

    .module-card-menu .dropdown-item i {
        text-align: center;
        width: 1rem;
    }

    .module-card-actions {
        z-index: 10;
    }

    .module-card-3d {
        border: 1px solid #e2e8f0 !important;
        border-radius: 1rem !important;
        background: #ffffff;
        box-shadow: 0 6px 20px rgba(15, 23, 42, .06) !important;
        position: relative;
        overflow: hidden;
        transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    .module-card-3d:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 28px rgba(15, 23, 42, .1) !important;
        border-color: #d6b7bc !important;
    }

    .module-image-area {
        height: 190px;
        width: 100%;
        overflow: hidden;
        background: linear-gradient(135deg, #4a0e17 0%, #2c070e 70%, #61402a 100%);
        position: relative;
    }

    .module-image-area::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(to top, rgba(44, 7, 14, 0.4), transparent 60%);
        pointer-events: none;
    }

    .module-image-area img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform .3s ease;
    }

    .module-card-3d:hover .module-image-area img {
        transform: scale(1.04);
    }

    .module-image-fallback {
        align-items: center;
        color: #fef08a;
        display: flex;
        font-size: 3rem;
        height: 100%;
        justify-content: center;
        position: relative;
        z-index: 1;
    }

    .module-image-fallback i {
        filter: drop-shadow(0 2px 6px rgba(0, 0, 0, .2));
    }

    .module-content {
        padding: 1.25rem;
        background: #ffffff;
    }

    .module-title {
        font-size: 1.15rem;
        font-weight: 700;
        color: #2c070e;
        margin-bottom: 0.5rem;
        letter-spacing: -0.02em;
    }

    .module-description {
        font-size: 0.875rem;
        color: #64748b;
        line-height: 1.6;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        margin-bottom: 0;
    }

    .module-program-badge {
        background: #f8ecee;
        color: var(--lemu-burgundy);
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Primary Burgundy Button with Gold Glow */
    .btn-burgundy-gold {
        background: linear-gradient(135deg, #4a0e17 0%, #2c070e 100%);
        color: #fef08a;
        border: 1px solid rgba(234, 179, 8, 0.4);
        box-shadow: 0 4px 15px rgba(74, 14, 23, 0.25);
        transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    }

    .btn-burgundy-gold:hover {
        background: linear-gradient(135deg, #5c121d, #380912);
        color: #ffffff;
        border-color: #eab308;
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(234, 179, 8, 0.35);
    }

    /* Tracking typography */
    .tracking-widest-caps {
        letter-spacing: 0.15em;
        text-transform: uppercase;
        font-size: 0.65rem;
        font-weight: 800;
    }

    @media (prefers-reduced-motion: reduce) {
        .animate-entrance,
        .module-card-3d,
        .module-image-area img,
        .module-term-chevron,
        .module-archive-toggle {
            animation: none;
            transition: none;
        }
    }

    @media (max-width: 576px) {
        .module-archive-toggle {
            bottom: 1rem;
            right: 1rem;
        }
    }
</style>

<div class="container pt-2 pb-5 animate-entrance">
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    
    {{-- Modern Header Section (Flushed UP to remove gap) --}}
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h2 class="fw-extrabold mb-1 text-slate-900 tracking-tightest h3">{{ $archiveView ? 'Archived Modules' : 'Modules' }}</h2>
            <p class="text-secondary small mb-0 font-medium">
                {{ $archiveView ? 'Select an academic year to view archived modules.' : 'Manage comprehensive learning tracks made up of bite-sized labs.' }}
            </p>
            @if(!$activeTerm && $termSetupExists)
                <p class="text-warning-emphasis small mb-0 mt-1">No active academic term. Content changes are paused until a term is activated.</p>
            @elseif(!$activeTerm)
                <p class="text-secondary small mb-0 mt-1">Academic terms are not configured yet. New modules will remain unassigned legacy content.</p>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(count($programOptions) > 1)
                <div class="dropdown">
                    <button class="btn btn-light border fw-semibold px-4 py-2.5 rounded-pill d-inline-flex align-items-center gap-2"
                            type="button"
                            id="chooseCourseDropdown"
                            data-bs-toggle="dropdown"
                            aria-expanded="false">
                        <i class="bi bi-journal-bookmark"></i>
                        <span>{{ $selectedProgramLabel ?? 'Choose Program' }}</span>
                        <i class="bi bi-chevron-down small"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="chooseCourseDropdown">
                        <li>
                            <a class="dropdown-item {{ $selectedCourseId === null ? 'active' : '' }}"
                               href="{{ route('admin.modules.index', array_filter([
                                    'archive' => $archiveView ? 1 : null,
                                    'academic_term_id' => $showLegacyModules ? 'legacy' : $selectedAcademicTermId,
                               ])) }}">All programs</a>
                        </li>
                        @foreach($programOptions as $programOption)
                            @if($programOption['scope'] !== 'all')
                            <li>
                                <a class="dropdown-item {{ $selectedProgramScope === $programOption['value'] ? 'active' : '' }}"
                                   href="{{ route('admin.modules.index', array_filter([
                                        'program_scope' => $programOption['value'],
                                        'archive' => $archiveView ? 1 : null,
                                        'academic_term_id' => $showLegacyModules ? 'legacy' : $selectedAcademicTermId,
                                   ])) }}">
                                    {{ $programOption['label'] }}
                                </a>
                            </li>
                            @endif
                        @endforeach
                    </ul>
                </div>
            @endif
            @if(!$archiveView && $courses->isNotEmpty() && ($activeTerm || !$termSetupExists))
                <button class="btn btn-burgundy-gold fw-bold px-4 py-2.5 rounded-pill d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#createModuleModal">
                    <i class="bi bi-plus-lg text-warning"></i>
                    <span>Add New Module</span>
                </button>
            @endif
        </div>
    </div>

    @if($archiveView && $terms->isNotEmpty())
        <div class="module-term-toolbar">
            <div class="module-term-filter">
                <label for="moduleAcademicTerm" class="form-label small fw-semibold mb-1">Academic term</label>
                <div class="dropdown">
                    <button
                        class="btn module-term-trigger w-100"
                        type="button"
                        id="moduleAcademicTerm"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-controls="moduleAcademicTermMenu"
                    >
                        <span class="text-truncate">{{ $selectedAcademicTerm?->academic_year ?? 'Choose a term' }}</span>
                        <span class="ms-auto">
                            <i class="bi bi-chevron-down module-term-chevron" aria-hidden="true"></i>
                        </span>
                    </button>
                    <ul class="dropdown-menu module-term-dropdown shadow" id="moduleAcademicTermMenu" aria-labelledby="moduleAcademicTerm">
                        @foreach($terms as $term)
                            <li>
                                <a
                                    class="dropdown-item {{ $selectedAcademicTermId === $term->id ? 'active' : '' }}"
                                    href="{{ route('admin.modules.index', array_filter([
                                        'archive' => 1,
                                        'program_scope' => $selectedProgramScope,
                                        'academic_term_id' => $term->id,
                                    ])) }}"
                                    @if($selectedAcademicTermId === $term->id) aria-current="page" @endif
                                >
                                    {{ $term->academic_year }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <div class="modules-grid">
        @forelse($modules ?? [] as $module)
            <div class="module-card-3d">
                
                @php($isActiveTermModule = $activeTerm && $module->academic_term_id === $activeTerm->id)
                @php($canUseModuleInActiveTerm = $activeTerm && in_array($module->course_id, $copyAvailableCourseIds, true) && ($module->major_id === null || in_array((int) $module->major_id, $copyAvailableMajorIds, true)))
                @php($showCopyToActiveTerm = ! $isActiveTermModule || $module->archived_at !== null)
                @php($canRestoreModule = $module->archived_at !== null && $isActiveTermModule && $canUseModuleInActiveTerm)
                @php($canArchiveModule = $module->archived_at === null)
                <div class="dropdown module-card-actions position-absolute top-0 end-0 p-3">
                    <button
                        class="btn module-card-menu-toggle shadow-sm"
                        type="button"
                        id="moduleActions{{ $module->id }}"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-controls="moduleActionsMenu{{ $module->id }}"
                        aria-label="More actions for {{ $module->title }}"
                        title="More actions"
                    >
                        <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end module-card-menu shadow" id="moduleActionsMenu{{ $module->id }}" aria-labelledby="moduleActions{{ $module->id }}">
                        @if($showCopyToActiveTerm)
                            <li>
                                <form
                                    action="{{ route('admin.modules.copy', $module) }}"
                                    method="POST"
                                    data-confirm-icon="question"
                                    data-confirm-title="Copy module to active term?"
                                    data-confirm-text="Topics and files will be copied without student history."
                                    data-confirm-button="Copy module"
                                >
                                    @csrf
                                    <button
                                        type="submit"
                                        class="dropdown-item"
                                        @disabled(! $canUseModuleInActiveTerm)
                                        @unless($canUseModuleInActiveTerm)
                                            title="The module’s program or major is not active in the current term."
                                        @endunless
                                    >
                                        <i class="bi bi-copy" aria-hidden="true"></i>
                                        Copy to active term
                                    </button>
                                </form>
                            </li>
                        @endif
                        <li>
                            <a href="{{ route('admin.modules.edit', $module) }}" class="dropdown-item">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                Edit module
                            </a>
                        </li>
                        @if($canRestoreModule)
                            <li>
                                <form
                                    action="{{ route('admin.modules.restore', $module) }}"
                                    method="POST"
                                    data-confirm-icon="question"
                                    data-confirm-title="Restore module?"
                                    data-confirm-text="If an active copy exists, its topics will be combined and student history from both modules will be preserved."
                                    data-confirm-button="Restore module"
                                >
                                    @csrf
                                    <button
                                        type="submit"
                                        class="dropdown-item"
                                        @disabled(! $canUseModuleInActiveTerm)
                                        @unless($canUseModuleInActiveTerm)
                                            title="The module’s program or major is not active in the current term."
                                        @endunless
                                    >
                                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                        Restore module
                                    </button>
                                </form>
                            </li>
                        @endif
                        @if($canArchiveModule)
                            <li>
                                <form action="{{ route('admin.modules.archive', $module) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="dropdown-item">
                                        <i class="bi bi-archive" aria-hidden="true"></i>
                                        Archive module
                                    </button>
                                </form>
                            </li>
                        @endif
                        @if($showCopyToActiveTerm || $canRestoreModule || $canArchiveModule)
                            <li><hr class="dropdown-divider"></li>
                        @endif
                        <li>
                            <button
                                type="button"
                                class="dropdown-item text-danger"
                                data-bs-toggle="modal"
                                data-bs-target="#deleteModuleModal{{ $module->id }}"
                            >
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                Delete module
                            </button>
                        </li>
                    </ul>
                </div>

                {{-- Entire card links to module detail view --}}
                <a
                    href="{{ route('admin.modules.show', array_filter([
                        'module' => $module,
                        'archive' => $archiveView ? 1 : null,
                        'academic_term_id' => $archiveView ? $selectedAcademicTermId : null,
                        'program_scope' => $archiveView ? $selectedProgramScope : null,
                    ])) }}"
                    class="module-card-link text-decoration-none"
                >
                    <div class="module-image-area">
                        @if($module->logo_path)
                            <img src="{{ asset('storage/' . $module->logo_path) }}" alt="" loading="lazy">
                        @else
                            <div class="module-image-fallback" role="img" aria-label="No cover image uploaded">
                                <i class="bi bi-journal-richtext" aria-hidden="true"></i>
                            </div>
                        @endif
                    </div>
                    
                    <div class="module-content">
                        <h5 class="module-title">{{ $module->title }}</h5>
                        <p class="module-description">{{ $module->description ?? 'No description provided for this module.' }}</p>
                    </div>
                </a>

                <div class="d-flex align-items-center gap-2 px-4 pb-4">
                    <span class="badge rounded-pill module-program-badge" title="{{ $module->course?->name ?? 'Program not assigned' }}{{ $module->major ? ' — '.$module->major->name : '' }}">
                        {{ $module->course?->name ?? 'Program not assigned' }}{{ $module->major ? ' — '.$module->major->name : '' }}
                    </span>
                </div>
            </div>

        @empty
            <div style="grid-column: 1 / -1;">
                <div class="card border-0 text-center py-6 shadow-sm rounded-4 bg-white" style="border-left: 6px solid var(--lemu-burgundy) !important;">
                    <div class="card-body py-5">
                        <div class="display-6 text-warning mb-3 opacity-75">
                            <i class="bi bi-folder2-open"></i>
                        </div>
                        @if($archiveView && $terms->isEmpty())
                            <h5 class="fw-bold text-slate-900 mb-1">No Academic Years Available</h5>
                            <p class="text-secondary small mb-0">There are no academic years available for your selected program.</p>
                        @elseif($archiveView && $selectedAcademicTermId === null)
                            <h5 class="fw-bold text-slate-900 mb-1">Choose a Term</h5>
                            <p class="text-secondary small mb-0">Select a term above to view archived modules.</p>
                        @elseif($archiveView)
                            <h5 class="fw-bold text-slate-900 mb-1">No Archived Modules Found</h5>
                            <p class="text-secondary small mb-0">There are no archived modules for {{ $selectedAcademicTerm?->academic_year }}.</p>
                        @else
                            <h5 class="fw-bold text-slate-900 mb-1">No Modules Found</h5>
                            <p class="text-secondary small mb-0">Click "Add New Module" to create a learning module for a program in your college.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endforelse
    </div>
</div>

<a
    class="module-archive-toggle"
    href="{{ route('admin.modules.index', array_filter([
        'archive' => $archiveView ? null : 1,
        'program_scope' => $selectedProgramScope,
    ])) }}"
    aria-label="{{ $archiveView ? 'Return to active modules' : 'View archived modules' }}"
    title="{{ $archiveView ? 'Return to active modules' : 'View archived modules' }}"
>
    <i class="bi {{ $archiveView ? 'bi-arrow-left' : 'bi-archive' }}" aria-hidden="true"></i>
</a>

@foreach($modules ?? [] as $module)
    <div class="modal fade" id="deleteModuleModal{{ $module->id }}" tabindex="-1" aria-labelledby="deleteModuleModalLabel{{ $module->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white border-bottom-0 px-4 pt-4" style="background: var(--lemu-burgundy);">
                    <h5 class="modal-title fw-bold" id="deleteModuleModalLabel{{ $module->id }}">Confirm Deletion</h5>
                    <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 text-center bg-white">
                    <div class="display-6 mb-3 text-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                    <h5 class="fw-bold text-slate-900 mb-2">Are you sure?</h5>
                    <p class="text-secondary small mb-0 px-2">
                        This permanently removes <strong>{{ $module->title }}</strong>. Assessment and study history will be preserved.
                    </p>
                </div>
                <div class="modal-footer bg-light border-top-0 px-4 pb-4 justify-content-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border" data-bs-dismiss="modal">Cancel</button>
                    <form action="{{ route('admin.modules.destroy', $module) }}" method="POST" class="m-0">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold shadow-sm">Yes, Delete Module</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endforeach

{{-- Create Module Modal with Logo Upload --}}
@if($courses->isNotEmpty() && ($activeTerm || !$termSetupExists))
    <div class="modal fade" id="createModuleModal" tabindex="-1" aria-labelledby="createModuleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header border-bottom-0 px-4 pt-4 text-white" style="background: var(--lemu-burgundy);">
                    <div>
                        <h5 class="modal-title fw-bold text-white" id="createModuleModalLabel">Add New Module</h5>
                        <small class="text-warning-subtle">Create a brand new module for an academic program.</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 bg-white">
                    <form action="{{ route('admin.modules.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-slate-700">Module Name</label>
                            <input type="text" name="title" class="form-control bg-light border-0 py-2.5 rounded-3" value="{{ old('title') }}" placeholder="e.g., Network Security" required>
                        </div>

                        <div class="mb-3">
                            <label for="newModuleProgramScope" class="form-label fw-bold small text-slate-700">Program and major</label>
                            <select id="newModuleProgramScope" name="program_scope" class="form-select bg-light border-0 py-2.5 rounded-3" required>
                                <option value="">Choose a program scope</option>
                                @foreach($programOptions as $programOption)
                                    @if($programOption['scope'] !== 'all')
                                        <option
                                            value="{{ $programOption['value'] }}"
                                            @selected(old('program_scope', $selectedScopeKind === 'all' ? '' : $selectedProgramScope) === $programOption['value'])
                                        >{{ $programOption['label'] }}</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('program_scope')<small class="text-danger">{{ $message }}</small>@enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-slate-700">Module Logo / Banner Image</label>
                            <input type="file" name="logo" class="form-control bg-light border-0 py-2.5 rounded-3" accept="image/*">
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold small text-slate-700">Description</label>
                            <textarea name="description" class="form-control bg-light border-0 rounded-3 p-3" rows="4" placeholder="Brief description of what this module covers...">{{ old('description') }}</textarea>
                        </div>

                        <div class="d-flex justify-content-end gap-2 pt-2">
                            <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold border" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-burgundy-gold rounded-pill px-4 fw-semibold shadow-sm">Create Module</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection