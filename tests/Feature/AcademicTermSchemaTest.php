<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudentEnrollment;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AcademicTermSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_same_program_can_have_the_same_topic_name_in_different_academic_years(): void
    {
        [$department, $course] = $this->createProgram();
        $firstTerm = $this->createTerm($department, '2025-2026');
        $secondTerm = $this->createTerm($department, '2026-2027');

        $firstTopic = Topic::create([
            'course_id' => $course->id,
            'academic_term_id' => $firstTerm->id,
            'name' => 'Cell Biology',
            'is_folder' => true,
        ]);
        $secondTopic = Topic::create([
            'course_id' => $course->id,
            'academic_term_id' => $secondTerm->id,
            'name' => 'Cell Biology',
            'is_folder' => true,
        ]);

        $this->assertSame($firstTerm->id, $firstTopic->academicTerm->id);
        $this->assertSame($secondTerm->id, $secondTopic->academicTerm->id);
        $this->assertDatabaseCount('topics', 2);
    }

    public function test_college_cannot_have_duplicate_terms_for_the_same_academic_year(): void
    {
        [$department] = $this->createProgram();
        $this->createTerm($department, '2026-2027');

        try {
            $this->createTerm($department, '2026-2027');
            $this->fail('A second annual term for the same college should violate the unique constraint.');
        } catch (QueryException) {
            $this->assertDatabaseCount('academic_terms', 1);
        }
    }

    public function test_student_can_have_only_one_program_enrollment_per_term(): void
    {
        [$department, $course] = $this->createProgram();
        $otherCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, '2026-2027');
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);

        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);

        $this->assertSame($student->id, $enrollment->student->id);
        $this->assertSame($term->id, $enrollment->academicTerm->id);

        try {
            StudentEnrollment::create([
                'user_id' => $student->id,
                'department_id' => $department->id,
                'course_id' => $otherCourse->id,
                'academic_term_id' => $term->id,
                'status' => StudentEnrollment::STATUS_ACTIVE,
            ]);
            $this->fail('A second program enrollment in the same term should violate the unique constraint.');
        } catch (QueryException) {
            $this->assertDatabaseCount('student_enrollments', 1);
        }
    }

    /**
     * @return array{Department, Course}
     */
    private function createProgram(): array
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);

        return [$department, $course];
    }

    private function createTerm(Department $department, string $academicYear): AcademicTerm
    {
        return AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => $academicYear,
        ]);
    }
}
