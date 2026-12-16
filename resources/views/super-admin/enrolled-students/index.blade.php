@extends('layouts.app')

@section('title', 'Enrolled Students | LEMU')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/super-admin/super-admin.css') }}">
@endpush

@section('content')
<main class="super-admin-page py-4 py-lg-5">
    <div class="container">
        <header class="super-admin-page-header mb-4">
            <div>
                <span class="super-admin-eyebrow">Enrollment overview</span>
                <h1 class="super-admin-page-title">Enrolled Students</h1>
                <p class="super-admin-page-subtitle">View student enrollment records by college, program, and academic year.</p>
            </div>
        </header>

        <section class="card border-0 shadow-sm rounded-4 mb-4" aria-labelledby="enrollment-filters-title">
            <div class="card-body p-3 p-lg-4">
                <div class="mb-3">
                    <h2 class="h5 fw-bold mb-1" id="enrollment-filters-title">Choose an enrollment group</h2>
                    <p class="small text-secondary mb-0">Choose each option in order. The student list appears after you select an academic year.</p>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <form method="GET" action="{{ route('super-admin.enrolled-students.index') }}">
                            <label for="college_id" class="form-label fw-semibold">
                                <span class="badge rounded-pill text-bg-primary me-1">1</span>College
                            </label>
                            <select id="college_id" name="college_id" class="form-select" onchange="this.form.submit()" required>
                                <option value="">Choose a college</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}" @selected($selectedDepartmentId === $department->id)>
                                        {{ $department->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <div class="col-12 col-md-4">
                        <form method="GET" action="{{ route('super-admin.enrolled-students.index') }}">
                            @if($selectedDepartmentId !== null)
                                <input type="hidden" name="college_id" value="{{ $selectedDepartmentId }}">
                            @endif
                            <label for="course_id" class="form-label fw-semibold">
                                <span class="badge rounded-pill text-bg-primary me-1">2</span>Program
                            </label>
                            <select id="course_id" name="course_id" class="form-select" onchange="this.form.submit()" required @disabled($selectedDepartmentId === null || $courses->isEmpty())>
                                <option value="">{{ $selectedDepartmentId === null ? 'Choose a college first' : 'Choose a program' }}</option>
                                @foreach($courses as $course)
                                    <option value="{{ $course->id }}" @selected($selectedCourseId === $course->id)>
                                        {{ $course->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    @if($selectedCourse !== null)
                        <div class="col-12 col-md-4">
                            <form method="GET" action="{{ route('super-admin.enrolled-students.index') }}">
                                <input type="hidden" name="college_id" value="{{ $selectedDepartmentId }}">
                                <input type="hidden" name="course_id" value="{{ $selectedCourseId }}">
                                <label for="academic_term_id" class="form-label fw-semibold">
                                    <span class="badge rounded-pill text-bg-primary me-1">3</span>Academic year
                                </label>
                                <select id="academic_term_id" name="academic_term_id" class="form-select" onchange="this.form.submit()" required @disabled($academicTerms->isEmpty())>
                                    <option value="">Choose an academic year</option>
                                    @foreach($academicTerms as $academicTerm)
                                        <option value="{{ $academicTerm->id }}" @selected($selectedAcademicTermId === $academicTerm->id)>
                                            {{ $academicTerm->academic_year }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                        </div>
                    @endif
                </div>

                @if($selectedCourse !== null && $academicTerms->isEmpty())
                    <div class="alert alert-info mt-3 mb-0" role="status">
                        No academic years are configured for {{ $selectedDepartment->name }} yet.
                    </div>
                @endif
            </div>
        </section>

        @if($selectedAcademicTerm !== null && $enrollments !== null)
            <section class="card border-0 shadow-sm rounded-4" aria-labelledby="enrolled-students-list-title">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-end gap-2 mb-3">
                        <div>
                            <span class="super-admin-eyebrow">Selected enrollment group</span>
                            <h2 class="h4 fw-bold mb-1" id="enrolled-students-list-title">{{ $selectedCourse->name }}</h2>
                            <p class="text-secondary mb-0">{{ $selectedDepartment->name }} <span aria-hidden="true">·</span> {{ $selectedAcademicTerm->academic_year }}</p>
                        </div>
                        <span class="badge rounded-pill text-bg-light border px-3 py-2">
                            {{ number_format($enrollments->total()) }} {{ \Illuminate\Support\Str::plural('student', $enrollments->total()) }}
                        </span>
                    </div>

                    @if($enrollments->isEmpty())
                        <div class="text-center rounded-4 bg-body-tertiary p-4">
                            <i class="bi bi-people fs-2 text-secondary" aria-hidden="true"></i>
                            <p class="fw-semibold mt-2 mb-1">No enrollment records for this selection</p>
                            <p class="small text-secondary mb-0">
                                No students are enrolled in {{ $selectedCourse->name }} for {{ $selectedAcademicTerm->academic_year }}.
                            </p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">Student ID</th>
                                        <th scope="col">Student</th>
                                        <th scope="col">Major</th>
                                        <th scope="col">Enrollment status</th>
                                        <th scope="col">Enrolled on</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($enrollments as $enrollment)
                                        @php
                                            $statusClass = match ($enrollment->status) {
                                                \App\Models\StudentEnrollment::STATUS_ACTIVE => 'text-bg-success',
                                                \App\Models\StudentEnrollment::STATUS_COMPLETED => 'text-bg-secondary',
                                                \App\Models\StudentEnrollment::STATUS_WITHDRAWN => 'text-bg-warning',
                                                default => 'text-bg-light',
                                            };
                                        @endphp
                                        <tr>
                                            <td class="text-nowrap">{{ $enrollment->student?->student_id_number ?: '—' }}</td>
                                            <td>
                                                <div class="fw-semibold">{{ $enrollment->student?->name ?: 'Student record unavailable' }}</div>
                                                <div class="small text-secondary">{{ $enrollment->student?->email ?: '—' }}</div>
                                            </td>
                                            <td>{{ $enrollment->major?->name ?: 'No major specified' }}</td>
                                            <td><span class="badge {{ $statusClass }}">{{ ucfirst($enrollment->status) }}</span></td>
                                            <td class="text-nowrap">{{ $enrollment->enrolled_at?->format('M j, Y') ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3">{{ $enrollments->links() }}</div>
                    @endif
                </div>
            </section>
        @endif
    </div>
</main>
@endsection
