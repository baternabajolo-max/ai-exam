@extends('layouts.app')

@section('content')
<style>
    .student-row[data-student-profile-url] {
        cursor: pointer;
    }

    .student-row[data-student-profile-url]:focus-visible {
        outline: 3px solid rgb(112 27 43 / 35%);
        outline-offset: -3px;
    }
</style>

<div class="container py-4 py-lg-5">
    
    {{-- Page Title & Quick Metrics --}}
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h2 class="h3 fw-bold text-slate-900 mb-1">Student Management</h2>
            <p class="text-muted small mb-0">Review pending registration requests and manage active student access.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2 rounded-pill fw-semibold small">
                <i class="bi bi-clock-history me-1"></i>{{ $pendingStudents->count() }} Pending Approval
            </span>
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill fw-semibold small">
                <i class="bi bi-person-check me-1"></i>{{ $approvedStudents->count() }} {{ $approvedStudentCountLabel }}
            </span>
        </div>
    </div>

    {{-- Main Container Card --}}
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        
        {{-- Card Header & Filter Navigation --}}
        <div class="card-header bg-white border-bottom p-3 p-md-4">
            <div class="row g-3 align-items-center justify-content-between">
                
                {{-- Status Filter Tabs --}}
                <div class="col-12 col-md-auto">
                    <ul class="nav nav-pills gap-1 bg-light p-1 rounded-pill d-inline-flex border" id="studentTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $showApprovedPanel ? '' : 'active' }} rounded-pill px-3 py-1.5 fs-7 fw-semibold" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending-panel" type="button" role="tab" aria-controls="pending-panel" aria-selected="{{ $showApprovedPanel ? 'false' : 'true' }}">
                                Pending Requests
                                <span class="badge bg-warning text-dark ms-1.5 rounded-pill">{{ $pendingStudents->count() }}</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $showApprovedPanel ? 'active' : '' }} rounded-pill px-3 py-1.5 fs-7 fw-semibold" id="approved-tab" data-bs-toggle="tab" data-bs-target="#approved-panel" type="button" role="tab" aria-controls="approved-panel" aria-selected="{{ $showApprovedPanel ? 'true' : 'false' }}">
                                {{ $approvedStudentTabLabel }}
                                <span class="badge bg-secondary-subtle text-secondary ms-1.5 rounded-pill">{{ $approvedStudents->count() }}</span>
                            </button>
                        </li>
                    </ul>
                </div>

                {{-- Quick Search Input --}}
                <div class="col-12 col-md-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-end-0 ps-3 text-muted">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" id="studentSearchInput" class="form-control border-start-0 ps-0 shadow-none" placeholder="Search by name, email, or program...">
                    </div>
                </div>

                <div class="col-12 col-md-5">
                    <form method="GET" action="{{ route('admin.students') }}" class="d-flex flex-column flex-md-row gap-2">
                        @if($facultyAcademicTerms->isNotEmpty())
                            <label class="visually-hidden" for="studentAcademicYearFilter">Filter students by academic year</label>
                            <select id="studentAcademicYearFilter" name="academic_year" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="current" @selected($selectedAcademicYear === 'current')>Current academic year</option>
                                <option value="all" @selected($selectedAcademicYear === 'all')>All academic years</option>
                                @foreach($facultyAcademicTerms as $academicTerm)
                                    @if($academicTerm->status === \App\Models\AcademicTerm::STATUS_ARCHIVED)
                                        <option value="{{ $academicTerm->id }}" @selected((string) $selectedAcademicYear === (string) $academicTerm->id)>
                                            {{ $academicTerm->academic_year }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        @endif
                        <label class="visually-hidden" for="studentProgramFilter">Filter students by program or major</label>
                        <select id="studentProgramFilter" name="program_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="" @selected($selectedProgramFilter === null)>All programs</option>
                            @foreach($programs as $program)
                                @if($program->majors->isEmpty())
                                    <option value="program:{{ $program->id }}" @selected($selectedProgramFilter === 'program:'.$program->id)>
                                        {{ $program->name }}
                                    </option>
                                @else
                                    @foreach($program->majors as $major)
                                        <option value="{{ $major->id }}" @selected((string) $selectedProgramFilter === (string) $major->id)>
                                            {{ $program->name }} — {{ $major->name }}
                                        </option>
                                    @endforeach
                                @endif
                            @endforeach
                        </select>
                    </form>
                </div>

            </div>
        </div>

        {{-- Tab Content Stream --}}
        <div class="tab-content" id="studentTabContent">
            
            {{-- PANEL 1: PENDING REQUESTS --}}
            <div class="tab-pane fade {{ $showApprovedPanel ? '' : 'show active' }}" id="pending-panel" role="tabpanel" aria-labelledby="pending-tab">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="pendingTable">
                        <thead class="bg-light-subtle border-bottom">
                            <tr class="text-uppercase text-muted fs-8 tracking-wider">
                                <th class="ps-4 py-3 fw-bold">Student Profile</th>
                                <th class="py-3 fw-bold">Program</th>
                                <th class="py-3 fw-bold">Status</th>
                                <th class="text-end pe-4 py-3 fw-bold">Approval Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($pendingStudents as $student)
                            <tr
                                class="student-row"
                                data-student-profile-url="{{ route('admin.students.show', $student) }}"
                                tabindex="0"
                                aria-label="Open profile for {{ $student->name }}"
                            >
                                {{-- Name & Email --}}
                                <td class="ps-4 py-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="avatar-circle bg-primary-subtle text-primary fw-bold rounded-circle d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; font-size: 0.85rem;">
                                            {{ strtoupper(substr($student->name, 0, 2)) }}
                                        </div>
                                        <div>
                                            <span class="fw-semibold text-slate-900 d-block student-name">{{ $student->name }}</span>
                                            <small class="text-muted student-email">{{ $student->email }}</small>
                                        </div>
                                    </div>
                                </td>

                                {{-- Program --}}
                                <td class="py-3 student-program">
                                    <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded-2 fw-medium">
                                        <i class="bi bi-mortarboard me-1 text-muted"></i>{{ $student->course->name ?? 'Unassigned' }}
                                    </span>
                                    @if($student->major)
                                        <small class="d-block text-muted mt-1">Major: {{ $student->major->name }}</small>
                                    @endif
                                </td>

                                {{-- Status Badge --}}
                                <td class="py-3">
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1.5 rounded-pill fw-semibold">
                                        <i class="bi bi-dot me-0.5 fs-6"></i>Pending
                                    </span>
                                </td>

                                {{-- Actions --}}
                                <td class="text-end pe-4 py-3">
                                    <div class="d-inline-flex gap-1.5">
                                        {{-- Approve --}}
                                        <form action="{{ route('admin.students.approve', $student->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success px-3 rounded-pill fw-semibold shadow-sm d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-check-lg"></i>
                                                <span>Approve</span>
                                            </button>
                                        </form>

                                        {{-- Reject --}}
                                        <form
                                            action="{{ route('admin.students.reject', $student->id) }}"
                                            method="POST"
                                            class="d-inline"
                                            data-confirm-title="Reject this registration request?"
                                            data-confirm-text="The student registration request will be rejected."
                                            data-confirm-button="Reject request"
                                        >
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-3 rounded-pill fw-semibold d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-x-lg"></i>
                                                <span>Reject</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">
                                    <div class="py-4">
                                        <i class="bi bi-inbox text-secondary display-6 d-block mb-2 opacity-50"></i>
                                        <p class="mb-0 fw-medium">No pending registration requests found</p>
                                        <small class="text-muted">New student requests will appear here for review.</small>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- PANEL 2: APPROVED STUDENTS --}}
            <div class="tab-pane fade {{ $showApprovedPanel ? 'show active' : '' }}" id="approved-panel" role="tabpanel" aria-labelledby="approved-tab">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="approvedTable">
                        <thead class="bg-light-subtle border-bottom">
                            <tr class="text-uppercase text-muted fs-8 tracking-wider">
                                <th class="ps-4 py-3 fw-bold">Student Profile</th>
                                <th class="py-3 fw-bold">Program</th>
                                <th class="py-3 fw-bold">Status</th>
                                <th class="text-end pe-4 py-3 fw-bold">Manage Access</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($approvedStudents as $student)
                            @php
                                $studentEnrollment = $student->studentEnrollments->first();
                                $studentStatusLabel = match ($studentEnrollment?->status) {
                                    \App\Models\StudentEnrollment::STATUS_COMPLETED => 'Archived',
                                    \App\Models\StudentEnrollment::STATUS_WITHDRAWN => 'Withdrawn',
                                    default => 'Active',
                                };
                            @endphp
                            <tr
                                class="student-row"
                                data-student-profile-url="{{ route('admin.students.show', $student) }}"
                                tabindex="0"
                                aria-label="Open profile for {{ $student->name }}"
                            >
                                {{-- Name & Email --}}
                                <td class="ps-4 py-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="avatar-circle bg-success-subtle text-success fw-bold rounded-circle d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; font-size: 0.85rem;">
                                            {{ strtoupper(substr($student->name, 0, 2)) }}
                                        </div>
                                        <div>
                                            <span class="fw-semibold text-slate-900 d-block student-name">{{ $student->name }}</span>
                                            <small class="text-muted student-email">{{ $student->email }}</small>
                                        </div>
                                    </div>
                                </td>

                                {{-- Program --}}
                                <td class="py-3 student-program">
                                    <span class="badge bg-light text-dark border px-2.5 py-1.5 rounded-2 fw-medium">
                                        <i class="bi bi-mortarboard me-1 text-muted"></i>{{ $studentEnrollment?->course?->name ?? $student->course?->name ?? 'Unassigned' }}
                                    </span>
                                    @if($studentEnrollment?->major ?? $student->major)
                                        <small class="d-block text-muted mt-1">Major: {{ $studentEnrollment?->major?->name ?? $student->major->name }}</small>
                                    @endif
                                </td>

                                {{-- Status Badge --}}
                                <td class="py-3">
                                    <span class="badge {{ $studentStatusLabel === 'Active' ? 'bg-success-subtle text-success border-success-subtle' : 'bg-secondary-subtle text-secondary border-secondary-subtle' }} border px-2.5 py-1.5 rounded-pill fw-semibold">
                                        <i class="bi {{ $studentStatusLabel === 'Active' ? 'bi-check-circle-fill' : 'bi-archive' }} me-1 small"></i>{{ $studentStatusLabel }}
                                    </span>
                                </td>

                                {{-- Actions --}}
                                <td class="text-end pe-4 py-3">
                                    <div class="d-inline-flex gap-1.5">
                                        <form
                                            action="{{ route('admin.students.reject', $student->id) }}"
                                            method="POST"
                                            class="d-inline"
                                            data-confirm-title="Revoke this student's access?"
                                            data-confirm-text="This student will lose access to their account and be removed from the active list. Enrollment history will be preserved."
                                            data-confirm-button="Revoke access"
                                        >
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-3 rounded-pill fw-medium d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-person-x"></i>
                                                <span>Revoke access</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">
                                    <div class="py-4">
                                        <i class="bi bi-people text-secondary display-6 d-block mb-2 opacity-50"></i>
                                        <p class="mb-0 fw-medium">No approved student accounts registered</p>
                                        <small class="text-muted">Approved student accounts will be listed here.</small>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

    </div>
</div>

{{-- Inline Client-side Search Filter Script --}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.location.hash === '#approved-panel') {
            const approvedTab = document.getElementById('approved-tab');
            bootstrap.Tab.getOrCreateInstance(approvedTab).show();
            window.requestAnimationFrame(function () {
                document.getElementById('approved-panel').scrollIntoView({ block: 'start' });
            });
        }

        document.querySelectorAll('.student-row[data-student-profile-url]').forEach(function (row) {
            const openStudentProfile = function () {
                window.location.assign(row.dataset.studentProfileUrl);
            };

            row.addEventListener('click', function (event) {
                if (event.target.closest('a, button, form, input, select, textarea, [data-bs-toggle]')) return;

                openStudentProfile();
            });

            row.addEventListener('keydown', function (event) {
                if (event.target !== row || !['Enter', ' '].includes(event.key)) return;

                event.preventDefault();
                openStudentProfile();
            });
        });

        const searchInput = document.getElementById('studentSearchInput');
        if (!searchInput) return;

        searchInput.addEventListener('keyup', function () {
            const query = this.value.toLowerCase().trim();
            const activePane = document.querySelector('.tab-pane.active');
            if (!activePane) return;

            const rows = activePane.querySelectorAll('tbody .student-row');
            rows.forEach(row => {
                const name = row.querySelector('.student-name')?.textContent.toLowerCase() || '';
                const email = row.querySelector('.student-email')?.textContent.toLowerCase() || '';
                const program = row.querySelector('.student-program')?.textContent.toLowerCase() || '';

                if (name.includes(query) || email.includes(query) || program.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    });
</script>
@endsection