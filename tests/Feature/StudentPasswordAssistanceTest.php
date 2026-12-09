<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\User;
use App\Notifications\StudentTemporaryPasswordNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StudentPasswordAssistanceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_faculty_resets_a_managed_student_password_and_student_must_change_it_before_continuing(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'password' => Hash::make('OldStudent!Pass'),
        ]);
        Notification::fake();

        $this->actingAs($faculty)
            ->get(route('admin.students'))
            ->assertSee('data-student-profile-url="'.route('admin.students.show', $student).'"', false)
            ->assertDontSee('View profile');

        $this->post(route('admin.students.password.reset', $student))
            ->assertRedirect(route('admin.students.show', $student));

        $temporaryPassword = session('temporary_password');
        $this->assertIsString($temporaryPassword);
        $this->assertMatchesRegularExpression('/^[a-z]{10,15}$/', $temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, $student->fresh()->password));
        $this->assertTrue($student->fresh()->must_change_password);
        $copyPasswordUrl = '';
        $renderedEmail = '';
        Notification::assertSentTo(
            $student,
            StudentTemporaryPasswordNotification::class,
            function (StudentTemporaryPasswordNotification $notification, array $channels) use ($student, $temporaryPassword, &$copyPasswordUrl, &$renderedEmail): bool {
                $copyPasswordUrl = $notification->copyPasswordUrl;
                $renderedEmail = (string) $notification->toMail($student)->render();

                return $notification->temporaryPassword === $temporaryPassword
                    && in_array('mail', $channels, true);
            },
        );
        $this->assertNotSame('', $copyPasswordUrl);
        $this->assertStringContainsString('Copy temporary password', $renderedEmail);
        $this->assertStringContainsString(htmlspecialchars($copyPasswordUrl, ENT_QUOTES), $renderedEmail);

        $this->get(route('admin.students.show', $student))
            ->assertSee('New password sent')
            ->assertSee($temporaryPassword)
            ->assertSee('Copy password')
            ->assertSee('Send new password');

        $this->post(route('logout'));
        $this->get($copyPasswordUrl)
            ->assertOk()
            ->assertSee($temporaryPassword)
            ->assertSee('data-copy-temporary-password', false)
            ->assertSee('bi-copy', false)
            ->assertSee('navigator.clipboard.writeText', false);
        $this->get($copyPasswordUrl.'&tampered=1')
            ->assertForbidden()
            ->assertSee('has expired or is invalid');
        $this->travel(25)->hours();
        try {
            $this->get($copyPasswordUrl)
                ->assertForbidden()
                ->assertSee('has expired or is invalid');
        } finally {
            $this->travelBack();
        }

        $this->post(route('login.submit'), [
            'email' => $student->email,
            'password' => $temporaryPassword,
        ])->assertRedirect(route('student.password.change'));

        $this->get(route('student.dashboard'))
            ->assertRedirect(route('student.password.change'));
        $this->get(route('student.password.change'))
            ->assertSee('Choose a new password')
            ->assertSee('Temporary password');

        $this->put(route('student.password.update'), [
            'current_password' => $temporaryPassword,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($student->fresh()->must_change_password);

        $this->put(route('student.password.update'), [
            'current_password' => $temporaryPassword,
            'password' => 'NewStudent!Pass',
            'password_confirmation' => 'NewStudent!Pass',
        ])->assertRedirect(route('student.dashboard'))
            ->assertSessionHas('success', 'Your password has been updated.');

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'must_change_password' => false,
        ]);
        $this->assertTrue(Hash::check('NewStudent!Pass', $student->fresh()->password));
        $this->get(route('student.dashboard'))->assertOk();
        $this->get($copyPasswordUrl)->assertNotFound();
    }

    public function test_faculty_cannot_reset_password_for_a_student_outside_managed_programs(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $otherCourse = Course::create(['name' => 'Teacher Education', 'code' => 'TE', 'department_id' => $otherDepartment->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $otherDepartment->id,
            'course_id' => $otherCourse->id,
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.students.password.reset', $student))
            ->assertNotFound();

        $this->assertTrue(Hash::check('password', $student->fresh()->password));
        $this->assertFalse($student->fresh()->must_change_password);
    }

    public function test_super_admin_can_reset_a_student_password_across_colleges(): void
    {
        $department = Department::create(['name' => 'Science', 'code' => 'SCI']);
        $course = Course::create(['name' => 'Biology', 'code' => 'BIO', 'department_id' => $department->id]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        Notification::fake();

        $this->actingAs($superAdmin)
            ->post(route('super-admin.students.password.reset', [
                'student' => $student,
                'college_id' => $department->id,
                'student_search' => $student->name,
            ]))
            ->assertRedirect(route('super-admin.students.show', [
                'student' => $student,
                'college_id' => $department->id,
                'student_search' => $student->name,
            ]))
            ->assertSessionHas('temporary_password');

        $this->assertTrue($student->fresh()->must_change_password);
        Notification::assertSentTo($student, StudentTemporaryPasswordNotification::class);

        $facultyAccount = User::factory()->create(['role' => 'admin']);
        $this->post(route('super-admin.students.password.reset', $facultyAccount))
            ->assertNotFound();
    }

    public function test_student_sessions_with_the_old_password_are_invalidated_after_a_staff_reset(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        Notification::fake();

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk();

        $this->actingAs($faculty)
            ->post(route('admin.students.password.reset', $student))
            ->assertRedirect(route('admin.students.show', $student));

        Notification::assertSentTo($student, StudentTemporaryPasswordNotification::class);
        $this->actingAs($student->fresh())
            ->get(route('student.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_student_cannot_reset_another_student_password(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $anotherStudent = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);

        $this->actingAs($student)
            ->post(route('admin.students.password.reset', $anotherStudent))
            ->assertRedirect(route('student.dashboard'));

        $this->assertTrue(Hash::check('password', $anotherStudent->fresh()->password));
        $this->assertFalse($anotherStudent->fresh()->must_change_password);

        $this->post(route('logout'));
        $this->post(route('admin.students.password.reset', $anotherStudent))
            ->assertRedirect(route('login'));
    }
}
