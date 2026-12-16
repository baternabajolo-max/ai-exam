<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class EnrolledStudentControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_program_and_academic_year_filters_appear_in_sequence_before_students_are_listed(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $academicTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $emptyAcademicTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2025-2026',
            'status' => AcademicTerm::STATUS_ARCHIVED,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'name' => 'Avery Enrolled',
        ]);
        StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $academicTerm->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.enrolled-students.index'))
            ->assertOk()
            ->assertSee($department->name)
            ->assertSee(route('super-admin.enrolled-students.index'))
            ->assertSee('id="course_id" name="course_id" class="form-select" onchange="this.form.submit()" required disabled', false)
            ->assertDontSee('id="academic_term_id"', false)
            ->assertDontSee($student->name);

        $this->get(route('super-admin.enrolled-students.index', ['college_id' => $department->id]))
            ->assertOk()
            ->assertSee($course->name)
            ->assertDontSee('id="course_id" name="course_id" class="form-select" onchange="this.form.submit()" required disabled', false)
            ->assertDontSee('id="academic_term_id"', false)
            ->assertDontSee($student->name);

        $this->get(route('super-admin.enrolled-students.index', [
            'college_id' => $department->id,
            'course_id' => $course->id,
        ]))
            ->assertOk()
            ->assertSee('id="academic_term_id"', false)
            ->assertSee($academicTerm->academic_year)
            ->assertSee($emptyAcademicTerm->academic_year)
            ->assertDontSee($student->name);

        $this->get(route('super-admin.enrolled-students.index', [
            'college_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $emptyAcademicTerm->id,
        ]))
            ->assertOk()
            ->assertSee('No enrollment records for this selection')
            ->assertDontSee($student->name);

        $this->get(route('super-admin.enrolled-students.index', [
            'college_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $academicTerm->id,
        ]))
            ->assertOk()
            ->assertSee($student->name);
    }

    public function test_student_list_only_contains_records_for_the_selected_college_program_and_year(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $otherCourse = Course::create([
            'name' => 'Computer Science',
            'code' => 'CS',
            'department_id' => $department->id,
        ]);
        $otherCollegeCourse = Course::create([
            'name' => 'Teaching',
            'code' => 'TEACH',
            'department_id' => $otherDepartment->id,
        ]);
        $academicTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $otherAcademicTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2025-2026',
            'status' => AcademicTerm::STATUS_ARCHIVED,
        ]);
        $otherCollegeTerm = AcademicTerm::create([
            'department_id' => $otherDepartment->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);

        $activeStudent = User::factory()->create([
            'role' => 'student',
            'name' => 'Avery Active',
        ]);
        $completedStudent = User::factory()->create([
            'role' => 'student',
            'name' => 'Jordan Completed',
        ]);
        $otherYearStudent = User::factory()->create([
            'role' => 'student',
            'name' => 'Casey Other Year',
        ]);
        $otherProgramStudent = User::factory()->create([
            'role' => 'student',
            'name' => 'Riley Other Program',
        ]);
        $otherCollegeStudent = User::factory()->create([
            'role' => 'student',
            'name' => 'Taylor Other College',
        ]);

        $this->createEnrollment($activeStudent, $department, $course, $academicTerm, StudentEnrollment::STATUS_ACTIVE);
        $this->createEnrollment($completedStudent, $department, $course, $academicTerm, StudentEnrollment::STATUS_COMPLETED);
        $this->createEnrollment($otherYearStudent, $department, $course, $otherAcademicTerm, StudentEnrollment::STATUS_ACTIVE);
        $this->createEnrollment($otherProgramStudent, $department, $otherCourse, $academicTerm, StudentEnrollment::STATUS_ACTIVE);
        $this->createEnrollment($otherCollegeStudent, $otherDepartment, $otherCollegeCourse, $otherCollegeTerm, StudentEnrollment::STATUS_ACTIVE);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.enrolled-students.index', [
                'college_id' => $department->id,
                'course_id' => $course->id,
            ]))
            ->assertOk()
            ->assertSee($academicTerm->academic_year)
            ->assertSee($otherAcademicTerm->academic_year);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.enrolled-students.index', [
                'college_id' => $department->id,
                'course_id' => $course->id,
                'academic_term_id' => $academicTerm->id,
            ]))
            ->assertOk()
            ->assertSee($activeStudent->name)
            ->assertSee($completedStudent->name)
            ->assertSee('Completed')
            ->assertDontSee($otherYearStudent->name)
            ->assertDontSee($otherProgramStudent->name)
            ->assertDontSee($otherCollegeStudent->name);
    }

    public function test_faculty_is_redirected_to_their_dashboard_from_the_super_admin_enrollment_directory(): void
    {
        $faculty = User::factory()->create(['role' => 'admin']);

        $this->actingAs($faculty)
            ->get(route('super-admin.enrolled-students.index'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_course_from_another_college_is_not_accepted_as_a_filter(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $otherCourse = Course::create([
            'name' => 'Teaching',
            'code' => 'TEACH',
            'department_id' => $otherDepartment->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.enrolled-students.index', [
                'college_id' => $department->id,
                'course_id' => $otherCourse->id,
            ]))
            ->assertNotFound();
    }

    private function createEnrollment(
        User $student,
        Department $department,
        Course $course,
        AcademicTerm $academicTerm,
        string $status,
    ): StudentEnrollment {
        return StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $academicTerm->id,
            'status' => $status,
        ]);
    }
}
