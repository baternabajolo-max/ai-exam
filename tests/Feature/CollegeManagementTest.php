<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Models\Module;
use App\Models\QuestionBankItem;
use App\Models\Result;
use App\Models\Reviewer;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\Test as AcademicTest;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CollegeManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_major_cannot_be_removed_while_a_student_depends_on_it(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        $major = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $college->id,
            'course_id' => $course->id,
            'major_id' => $major->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->delete(route('super-admin.majors.destroy', $major))
            ->assertSessionHasErrors('major');
        $this->assertDatabaseHas('majors', ['id' => $major->id]);

        $student->update(['major_id' => null]);
        $this->delete(route('super-admin.majors.destroy', $major))
            ->assertSessionHas('success', 'Major removed successfully.');
        $this->assertDatabaseMissing('majors', ['id' => $major->id]);
    }

    public function test_major_cannot_be_removed_while_question_bank_items_depend_on_it(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        $major = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $topic = Topic::create([
            'course_id' => $course->id,
            'name' => 'Language Arts',
        ]);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'major_id' => $major->id,
            'topic_id' => $topic->id,
            'question' => 'Which language is selected?',
            'options' => ['English', 'French', 'Spanish', 'German'],
            'correct_answer' => 'English',
            'topic' => $topic->name,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->delete(route('super-admin.majors.destroy', $major))
            ->assertSessionHasErrors('major');

        $this->assertDatabaseHas('majors', ['id' => $major->id]);
    }

    public function test_super_admin_can_save_multiple_majors_in_one_request(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->postJson(route('super-admin.courses.majors.store', $course), [
                'major_names' => ['Mathematics', 'Science', 'English'],
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Majors saved to Secondary Education.')
            ->assertJsonPath('majors.0.name', 'Mathematics')
            ->assertJsonPath('majors.2.name', 'English');

        $this->assertDatabaseHas('majors', ['course_id' => $course->id, 'name' => 'Science']);
        $this->assertDatabaseCount('majors', 3);
    }

    public function test_super_admin_cannot_partially_save_a_batch_with_an_existing_major(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        Major::create(['course_id' => $course->id, 'name' => 'English']);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->postJson(route('super-admin.courses.majors.store', $course), [
                'major_names' => ['Science', 'English'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('major_names');

        $this->assertDatabaseMissing('majors', ['course_id' => $course->id, 'name' => 'Science']);
        $this->assertDatabaseCount('majors', 1);
    }

    public function test_super_admin_can_remove_an_unused_major_without_leaving_the_college_modal(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        $major = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->deleteJson(route('super-admin.majors.destroy', $major))
            ->assertOk()
            ->assertJsonPath('id', $major->id)
            ->assertJsonPath('message', 'Major removed successfully.');

        $this->assertDatabaseMissing('majors', ['id' => $major->id]);
    }

    public function test_super_admin_college_page_displays_college_labels_and_course_edit_form(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $course = Course::create([
            'name' => 'Information Technology',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.departments.index'))
            ->assertSee('Colleges & courses')
            ->assertDontSee('>Analytics</a>', false)
            ->assertSee('Create college')
            ->assertSee('Manage college')
            ->assertSee('College of Computing')
            ->assertSee('Information Technology')
            ->assertDontSee('COC')
            ->assertSee(route('super-admin.courses.update', $course), false)
            ->assertDontSee('college-code')
            ->assertDontSee('name="code"', false)
            ->assertDontSee('BSIT')
            ->assertDontSee('Edit course names or codes')
            ->assertSee('sweetalert2@11.26.3/dist/sweetalert2.min.css')
            ->assertSee('sweetalert2@11.26.3/dist/sweetalert2.all.min.js')
            ->assertSee('js/confirm-actions.js')
            ->assertSee('data-confirm-title="Permanently delete this program?"', false)
            ->assertSee('data-confirm-button="Delete program"', false)
            ->assertSee('This program will be permanently deleted. Faculty accounts assigned to it will remain.')
            ->assertSee('data-confirm-title="Permanently delete this college?"', false)
            ->assertSee('data-confirm-button="Delete college"', false)
            ->assertSee('This college has related records.')
            ->assertDontSee('Archive')
            ->assertSee('id="collegeModal'.$college->id.'"', false);
    }

    public function test_adding_a_course_reopens_the_college_settings_modal(): void
    {
        $college = Department::create(['name' => 'College of Teachers Education', 'code' => 'CTE']);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->followingRedirects()
            ->post(route('super-admin.departments.courses.store', $college), [
                'name' => 'Bachelor of Elementary Education',
            ])
            ->assertOk()
            ->assertSee('Bachelor of Elementary Education')
            ->assertSee('data-open-after-redirect', false)
            ->assertSee('Course added to College of Teachers Education');

        $this->assertDatabaseHas('courses', [
            'department_id' => $college->id,
            'name' => 'Bachelor of Elementary Education',
        ]);
    }

    public function test_super_admin_college_settings_shows_major_tags_and_a_save_control(): void
    {
        $college = Department::create(['name' => 'College of Education', 'code' => 'COE']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $college->id,
        ]);
        Major::create(['course_id' => $course->id, 'name' => 'English']);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.departments.index'))
            ->assertSee('data-major-entry', false)
            ->assertSee('data-major-remove-url="'.route('super-admin.majors.destroy', Major::query()->sole()).'"', false)
            ->assertSee('>Save</button>', false)
            ->assertSee('Type a name and a comma to add it')
            ->assertSee('js/super-admin/college-settings.js')
            ->assertDontSee('Add major');
    }

    public function test_super_admin_can_create_multiple_colleges_with_generated_unique_codes(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->from(route('super-admin.departments.index'))
            ->post(route('super-admin.departments.store'), ['name' => 'College of Computing'])
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHas('success', 'College created successfully.');

        $this->from(route('super-admin.departments.index'))
            ->post(route('super-admin.departments.store'), ['name' => 'College of Arts'])
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHas('success', 'College created successfully.');

        $this->assertDatabaseHas('departments', [
            'name' => 'College of Computing',
            'code' => 'COL',
        ]);
        $this->assertDatabaseHas('departments', [
            'name' => 'College of Arts',
            'code' => 'COL1',
        ]);
    }

    public function test_admin_faculty_page_assigns_faculty_to_colleges(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $faculty = User::factory()->create([
            'name' => 'Faculty Member',
            'role' => 'admin',
            'department_id' => $college->id,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->get(route('super-admin.users.index'))
            ->assertSee('sweetalert2@11.26.3/dist/sweetalert2.min.css')
            ->assertSee('sweetalert2@11.26.3/dist/sweetalert2.all.min.js')
            ->assertSee('js/confirm-actions.js')
            ->assertSee('College faculty')
            ->assertSee('Faculty Accounts')
            ->assertSee('faculty accounts assigned to colleges')
            ->assertSee('Faculty member')
            ->assertSee('Faculty')
            ->assertSee('College')
            ->assertSee('College of Computing')
            ->assertSee('class="delete-form delete-faculty"', false)
            ->assertSee('data-confirm-title="Delete this faculty account?"', false)
            ->assertSee('data-confirm-button="Delete faculty"', false)
            ->assertDontSee('onsubmit="return confirm(', false);

        $this->assertDatabaseHas('users', [
            'id' => $faculty->id,
            'role' => 'admin',
        ]);
    }

    public function test_super_admin_results_route_uses_college_terminology(): void
    {
        Department::create(['name' => 'College of Computing', 'code' => 'COC']);

        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $this->actingAs($superAdmin)
            ->get(route('super-admin.leaderboard'))
            ->assertRedirect(route('super-admin.results.index'));

        $this->get(route('super-admin.results.index'))
            ->assertSee('Results')
            ->assertSee('College')
            ->assertSee('College of Computing');
    }

    public function test_super_admin_can_update_course_name_without_changing_internal_code(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $course = Course::create([
            'name' => 'Information Technology',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->from(route('super-admin.departments.index'))
            ->put(route('super-admin.courses.update', $course), [
                'name' => 'Computer Science',
            ])
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHas('success', 'Course updated successfully.');

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'name' => 'Computer Science',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);
    }

    public function test_duplicate_college_name_is_rejected_without_changing_college(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        Department::create(['name' => 'College of Arts', 'code' => 'COA']);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->from(route('super-admin.departments.index'))
            ->put(route('super-admin.departments.update', $college), [
                'name' => 'College of Arts',
            ])
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('departments', [
            'id' => $college->id,
            'name' => 'College of Computing',
        ]);
    }

    public function test_super_admin_can_delete_program_and_its_student_learning_records(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $course = Course::create([
            'name' => 'Information Technology',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);
        $term = AcademicTerm::create([
            'department_id' => $college->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $term->courses()->attach($course->id);
        $topic = Topic::create([
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'name' => 'Networks',
            'is_folder' => false,
        ]);
        $questionBankItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'question' => 'Which layer routes packets?',
            'options' => ['Network', 'Data link'],
            'correct_answer' => 'Network',
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $college->id,
            'course_id' => $course->id,
        ]);
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $student->id,
            'data' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $college->id,
            'course_id' => $course->id,
        ]);
        $course->facultyMembers()->attach($faculty->id);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $college->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $module = Module::create([
            'title' => 'Networking',
            'department_id' => $college->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
        ]);
        $subtopic = Subtopic::create([
            'module_id' => $module->id,
            'academic_term_id' => $term->id,
            'title' => 'Network layers',
        ]);
        $test = AcademicTest::create([
            'title' => 'Networking quiz',
            'department_id' => $college->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'subtopic_id' => $subtopic->id,
        ]);
        $result = Result::create([
            'user_id' => $student->id,
            'test_id' => $test->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $enrollment->id,
            'score' => 1,
            'total_questions' => 1,
            'passed' => true,
        ]);
        $studySession = StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $subtopic->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $enrollment->id,
            'activity_date' => '2026-12-08',
            'active_seconds' => 60,
            'started_at' => now(),
            'last_heartbeat_at' => now(),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->from(route('super-admin.departments.index'))
            ->delete(route('super-admin.courses.destroy', $course))
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHas('success', 'Program and its related student records were permanently deleted.');

        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('modules', ['id' => $module->id]);
        $this->assertDatabaseMissing('subtopics', ['id' => $subtopic->id]);
        $this->assertDatabaseMissing('tests', ['id' => $test->id]);
        $this->assertDatabaseMissing('results', ['id' => $result->id]);
        $this->assertDatabaseMissing('study_sessions', ['id' => $studySession->id]);
        $this->assertDatabaseMissing('student_enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('users', ['id' => $student->id]);
        $this->assertDatabaseMissing('academic_term_courses', [
            'academic_term_id' => $term->id,
            'course_id' => $course->id,
        ]);
        $this->assertDatabaseMissing('topics', ['id' => $topic->id]);
        $this->assertDatabaseMissing('question_bank_items', ['id' => $questionBankItem->id]);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $student->id,
        ]);
        $this->assertDatabaseHas('academic_terms', ['id' => $term->id]);
        $this->assertDatabaseHas('users', [
            'id' => $faculty->id,
            'department_id' => $college->id,
            'course_id' => null,
        ]);
    }

    public function test_super_admin_can_delete_college_and_term_dependent_records(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $course = Course::create([
            'name' => 'Information Technology',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);
        $term = AcademicTerm::create([
            'department_id' => $college->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $term->courses()->attach($course->id);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $college->id,
            'course_id' => $course->id,
        ]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $college->id,
            'course_id' => $course->id,
        ]);
        $course->facultyMembers()->attach($faculty->id);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $college->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $module = Module::create([
            'title' => 'Networking',
            'department_id' => $college->id,
            'academic_term_id' => $term->id,
        ]);
        $subtopic = Subtopic::create([
            'module_id' => $module->id,
            'academic_term_id' => $term->id,
            'title' => 'Network layers',
        ]);
        $test = AcademicTest::create([
            'title' => 'Networking quiz',
            'department_id' => $college->id,
            'academic_term_id' => $term->id,
            'subtopic_id' => $subtopic->id,
        ]);
        $result = Result::create([
            'user_id' => $student->id,
            'test_id' => $test->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $enrollment->id,
            'score' => 1,
            'total_questions' => 1,
            'passed' => true,
        ]);
        $studySession = StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $subtopic->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $enrollment->id,
            'activity_date' => '2026-12-08',
            'active_seconds' => 60,
            'started_at' => now(),
            'last_heartbeat_at' => now(),
        ]);
        $reviewer = Reviewer::create([
            'title' => 'Networking reviewer',
            'department_id' => $college->id,
            'uploaded_by' => $faculty->id,
            'file_path' => 'reviewers/networking.pdf',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->from(route('super-admin.departments.index'))
            ->delete(route('super-admin.departments.destroy', $college))
            ->assertRedirect(route('super-admin.departments.index'))
            ->assertSessionHas('success', 'College and its related student records were permanently deleted.');

        $this->assertDatabaseMissing('departments', ['id' => $college->id]);
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
        $this->assertDatabaseMissing('academic_terms', ['id' => $term->id]);
        $this->assertDatabaseMissing('modules', ['id' => $module->id]);
        $this->assertDatabaseMissing('subtopics', ['id' => $subtopic->id]);
        $this->assertDatabaseMissing('tests', ['id' => $test->id]);
        $this->assertDatabaseMissing('results', ['id' => $result->id]);
        $this->assertDatabaseMissing('study_sessions', ['id' => $studySession->id]);
        $this->assertDatabaseMissing('student_enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('users', ['id' => $student->id]);
        $this->assertDatabaseMissing('reviewers', ['id' => $reviewer->id]);
        $this->assertDatabaseHas('users', [
            'id' => $faculty->id,
            'department_id' => null,
            'course_id' => null,
        ]);
    }

    public function test_college_admin_cannot_update_course(): void
    {
        $college = Department::create(['name' => 'College of Computing', 'code' => 'COC']);
        $course = Course::create([
            'name' => 'Information Technology',
            'code' => 'BSIT',
            'department_id' => $college->id,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('super-admin.courses.update', $course), [
                'name' => 'Unauthorized update',
                'code' => 'NOPE',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'name' => 'Information Technology',
            'code' => 'BSIT',
        ]);
    }
}
