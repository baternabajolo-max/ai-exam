<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EnrolledStudentController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'college_id' => ['nullable', 'integer', 'exists:departments,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'academic_term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
        ]);

        $selectedDepartmentId = isset($validated['college_id']) ? (int) $validated['college_id'] : null;
        $selectedCourseId = isset($validated['course_id']) ? (int) $validated['course_id'] : null;
        $selectedAcademicTermId = isset($validated['academic_term_id']) ? (int) $validated['academic_term_id'] : null;

        abort_if($selectedCourseId !== null && $selectedDepartmentId === null, 404);
        abort_if(
            $selectedAcademicTermId !== null
                && ($selectedDepartmentId === null || $selectedCourseId === null),
            404,
        );

        $departments = Department::query()
            ->orderBy('name')
            ->get(['id', 'name']);
        $selectedDepartment = $selectedDepartmentId === null
            ? null
            : Department::query()->findOrFail($selectedDepartmentId);
        $courses = collect();
        $selectedCourse = null;
        $academicTerms = collect();
        $selectedAcademicTerm = null;
        $enrollments = null;

        if ($selectedDepartment !== null) {
            $courses = Course::query()
                ->where('department_id', $selectedDepartment->id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        if ($selectedCourseId !== null) {
            $selectedCourse = Course::query()
                ->where('department_id', $selectedDepartment->id)
                ->findOrFail($selectedCourseId);

            $academicTerms = AcademicTerm::query()
                ->where('department_id', $selectedDepartment->id)
                ->orderByDesc('academic_year')
                ->get(['id', 'academic_year', 'status']);

            if ($selectedAcademicTermId !== null) {
                $selectedAcademicTerm = $academicTerms->find($selectedAcademicTermId);
                abort_if($selectedAcademicTerm === null, 404);

                $enrollments = StudentEnrollment::query()
                    ->where('department_id', $selectedDepartment->id)
                    ->where('course_id', $selectedCourse->id)
                    ->where('academic_term_id', $selectedAcademicTerm->id)
                    ->whereHas('student', fn (Builder $query) => $query->where('role', 'student'))
                    ->with([
                        'student:id,name,email,student_id_number',
                        'major:id,name',
                    ])
                    ->orderBy('id')
                    ->paginate(25)
                    ->withQueryString();
            }
        }

        return view('super-admin.enrolled-students.index', compact(
            'academicTerms',
            'courses',
            'departments',
            'enrollments',
            'selectedAcademicTerm',
            'selectedAcademicTermId',
            'selectedCourse',
            'selectedCourseId',
            'selectedDepartment',
            'selectedDepartmentId',
        ));
    }
}
