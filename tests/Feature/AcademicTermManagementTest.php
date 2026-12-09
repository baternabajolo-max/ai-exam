<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Models\Module;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\Test as StudentTest;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AcademicTermManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_super_admin_creates_and_activates_a_term_with_only_selected_program_offerings(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $offeredCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $unofferedCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $major = Major::create(['course_id' => $offeredCourse->id, 'name' => 'Software Systems']);
        $unofferedMajor = Major::create(['course_id' => $offeredCourse->id, 'name' => 'Data Science']);
        $offeredStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $offeredCourse->id,
            'major_id' => $major->id,
        ]);
        $unofferedStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $unofferedCourse->id,
        ]);
        $studentWithUnofferedMajor = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $offeredCourse->id,
            'major_id' => $unofferedMajor->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.store'), [
                'department_id' => $department->id,
                'academic_year' => '2026-2027',
                'starts_on' => '2026-08-01',
                'ends_on' => '2026-12-20',
                'course_ids' => [$offeredCourse->id],
                'major_ids' => [$offeredCourse->id => [$major->id]],
            ])
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $term = AcademicTerm::query()->sole();
        $this->assertSame(AcademicTerm::STATUS_DRAFT, $term->status);
        $this->assertDatabaseHas('academic_term_courses', [
            'academic_term_id' => $term->id,
            'course_id' => $offeredCourse->id,
            'majors_restricted' => true,
        ]);
        $this->assertDatabaseHas('academic_term_course_majors', [
            'academic_term_id' => $term->id,
            'course_id' => $offeredCourse->id,
            'major_id' => $major->id,
        ]);
        $this->assertDatabaseMissing('academic_term_courses', [
            'academic_term_id' => $term->id,
            'course_id' => $unofferedCourse->id,
        ]);

        $this->post(route('super-admin.academic-terms.activate', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $term->fresh()->status);
        $this->assertDatabaseHas('student_enrollments', [
            'user_id' => $offeredStudent->id,
            'academic_term_id' => $term->id,
            'course_id' => $offeredCourse->id,
            'major_id' => $major->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseMissing('student_enrollments', [
            'user_id' => $unofferedStudent->id,
            'academic_term_id' => $term->id,
        ]);
        $this->assertDatabaseMissing('student_enrollments', [
            'user_id' => $studentWithUnofferedMajor->id,
            'academic_term_id' => $term->id,
        ]);
        $this->get(route('super-admin.academic-terms.index'))
            ->assertSee('End College Term')
            ->assertSee('data-confirm-title="End this college term?"', false)
            ->assertSee('data-confirm-button="End college term"', false)
            ->assertSee('data-term-row', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('id="academic-term-details-modal"', false)
            ->assertSee('data-term-template="'.$term->id.'"', false)
            ->assertDontSee('data-term-details', false)
            ->assertDontSee('<th scope="col" class="text-end">Actions</th>', false)
            ->assertDontSee('term-year-toggle', false)
            ->assertSee('End Program');

        Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE-ALT',
            'department_id' => $department->id,
        ]);

        $response = $this->get(route('super-admin.academic-terms.index'))
            ->assertOk()
            ->assertSee('Academic Terms')
            ->assertSee('Academic Calendar')
            ->assertSee('All Terms')
            ->assertSee('Set Up New Academic Term')
            ->assertSee('Shared Term Period')
            ->assertSee('College Program')
            ->assertSee('Configured Terms')
            ->assertSee('Create Term')
            ->assertSee('Browse Terms')
            ->assertSee('Save Draft Term')
            ->assertSee('data-major-options', false)
            ->assertSee('name="major_ids['.$offeredCourse->id.'][]"', false)
            ->assertSee('Software Engineering')
            ->assertSee('Start with a draft. Review its program offering before activation.')
            ->assertSee('data-college-tab', false)
            ->assertSee('Starts On (Optional)')
            ->assertSee('Ends On (Optional)')
            ->assertSee('name="academic_year"', false)
            ->assertDontSee('name="semester"', false);

        $this->assertSame(2, preg_match_all('/<input\b(?=[^>]*\bname="course_ids\[\]")/s', $response->getContent()));
        $this->assertSame(1, preg_match_all('/<fieldset\b[^>]*data-major-options/s', $response->getContent()));
    }

    public function test_year_options_roll_forward_after_manual_archival_and_reject_out_of_window_years(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.academic-terms.index'))
            ->assertViewHas('availableAcademicYearsByDepartment', fn ($years): bool => $years->get($department->id) === [
                '2026-2027',
                '2027-2028',
                '2028-2029',
            ]);

        $this->from(route('super-admin.academic-terms.index'))
            ->post(route('super-admin.academic-terms.store'), [
                'department_id' => $department->id,
                'academic_year' => '2030-2031',
                'course_ids' => [$course->id],
            ])
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors('academic_year');

        $this->assertDatabaseCount('academic_terms', 0);

        $activeTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);

        $this->post(route('super-admin.academic-terms.archive', $activeTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $this->get(route('super-admin.academic-terms.index'))
            ->assertViewHas('availableAcademicYearsByDepartment', fn ($years): bool => $years->get($department->id) === [
                '2027-2028',
                '2028-2029',
                '2029-2030',
            ]);
    }

    public function test_term_creation_requires_selected_majors_to_belong_to_each_selected_program(): void
    {
        $this->travelTo('2026-12-09 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $otherCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        Major::create(['course_id' => $course->id, 'name' => 'Software Systems']);
        $foreignMajor = Major::create(['course_id' => $otherCourse->id, 'name' => 'Business Systems']);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $termInput = [
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'course_ids' => [$course->id],
        ];

        $this->actingAs($superAdmin)
            ->from(route('super-admin.academic-terms.index'))
            ->post(route('super-admin.academic-terms.store'), $termInput)
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors('major_ids.'.$course->id);

        $this->from(route('super-admin.academic-terms.index'))
            ->post(route('super-admin.academic-terms.store'), [
                ...$termInput,
                'major_ids' => [$course->id => [$foreignMajor->id]],
            ])
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors('major_ids.'.$course->id);

        $this->assertDatabaseCount('academic_terms', 0);
        $this->assertDatabaseCount('academic_term_course_majors', 0);
    }

    public function test_year_options_accept_legacy_spacing_in_saved_academic_years(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026 – 2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.academic-terms.index'))
            ->assertViewHas('availableAcademicYearsByDepartment', fn ($years): bool => $years->get($department->id) === [
                '2026-2027',
                '2027-2028',
                '2028-2029',
            ])
            ->assertViewHas('configuredAcademicYearsByDepartment', fn ($years): bool => $years->get($department->id) === [
                '2026-2027',
            ]);
    }

    public function test_invalid_legacy_year_keeps_the_page_available_and_blocks_creation_without_changing_records(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $legacyTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => 'lol',
            'status' => AcademicTerm::STATUS_ARCHIVED,
        ]);
        $legacyTerm->courses()->attach($course);
        StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $legacyTerm->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $legacyYearError = 'Review the existing invalid academic-year record for this college before creating another term.';

        $this->actingAs($superAdmin)
            ->get(route('super-admin.academic-terms.index'))
            ->assertSee('Term creation is paused.')
            ->assertSee('lol')
            ->assertDontSee('Reopen term')
            ->assertViewHas('availableAcademicYearsByDepartment', fn ($years): bool => $years->get($department->id) === null);

        $this->from(route('super-admin.academic-terms.index'))
            ->post(route('super-admin.academic-terms.store'), [
                'department_id' => $department->id,
                'academic_year' => '2026-2027',
                'course_ids' => [$course->id],
            ])
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors(['academic_year' => $legacyYearError]);

        $this->assertModelExists($legacyTerm);
        $this->assertDatabaseCount('academic_terms', 1);
        $this->assertDatabaseCount('student_enrollments', 1);
        $this->assertDatabaseHas('academic_term_courses', [
            'academic_term_id' => $legacyTerm->id,
            'course_id' => $course->id,
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'user_id' => $student->id,
            'academic_term_id' => $legacyTerm->id,
        ]);
    }

    public function test_super_admin_can_delete_an_unused_term_and_its_enrollment_and_offering_links(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create([
            'name' => 'Civil Engineering',
            'code' => 'CIVIL',
            'department_id' => $department->id,
        ]);
        $students = User::factory()->count(2)->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $term = $this->createTerm($department, $course, 'lol', AcademicTerm::STATUS_ARCHIVED);
        foreach ($students as $student) {
            StudentEnrollment::create([
                'user_id' => $student->id,
                'department_id' => $department->id,
                'course_id' => $course->id,
                'academic_term_id' => $term->id,
                'status' => StudentEnrollment::STATUS_ACTIVE,
            ]);
        }
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.academic-terms.index'))
            ->assertSee('Delete term')
            ->assertSee(route('super-admin.academic-terms.destroy', $term), false);

        $this->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term deleted. Its enrollments and program offerings were removed.');

        $this->assertDatabaseMissing('academic_terms', ['id' => $term->id]);
        $this->assertDatabaseMissing('student_enrollments', ['academic_term_id' => $term->id]);
        $this->assertDatabaseMissing('academic_term_courses', ['academic_term_id' => $term->id]);
        $this->assertModelExists($course);
        foreach ($students as $student) {
            $this->assertModelExists($student);
        }
    }

    public function test_term_with_learning_content_cannot_be_deleted(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ARCHIVED);
        $module = Module::create([
            'title' => 'Foundations',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'This term cannot be deleted because learning or assessment activity is attached.',
            ]);

        $this->assertModelExists($term);
        $this->assertModelExists($module);
        $this->assertDatabaseHas('academic_term_courses', [
            'academic_term_id' => $term->id,
            'course_id' => $course->id,
        ]);
    }

    public function test_term_with_an_assessment_cannot_be_deleted(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ARCHIVED);
        $test = StudentTest::create([
            'title' => 'Historical assessment',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'is_general' => true,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'This term cannot be deleted because learning or assessment activity is attached.',
            ]);

        $this->assertModelExists($term);
        $this->assertModelExists($test);
    }

    public function test_result_linked_to_term_enrollment_prevents_deletion(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ARCHIVED);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $test = StudentTest::create([
            'title' => 'General assessment',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'is_general' => true,
        ]);
        $result = Result::create([
            'user_id' => $student->id,
            'test_id' => $test->id,
            'student_enrollment_id' => $enrollment->id,
            'score' => 1,
            'total_questions' => 1,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'This term cannot be deleted because learning or assessment activity is attached.',
            ]);

        $this->assertModelExists($term);
        $this->assertModelExists($enrollment);
        $this->assertModelExists($result);
    }

    public function test_study_session_linked_to_term_enrollment_prevents_deletion(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ARCHIVED);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $module = Module::create([
            'title' => 'Shared Foundations',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $subtopic = Subtopic::create([
            'module_id' => $module->id,
            'title' => 'Core concepts',
        ]);
        $session = StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $subtopic->id,
            'student_enrollment_id' => $enrollment->id,
            'activity_date' => today(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'This term cannot be deleted because learning or assessment activity is attached.',
            ]);

        $this->assertModelExists($term);
        $this->assertModelExists($enrollment);
        $this->assertModelExists($session);
    }

    public function test_active_term_cannot_be_deleted(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'Archive this active term before deleting it.',
            ]);

        $this->assertModelExists($term);
    }

    public function test_non_super_admin_cannot_delete_a_term(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $term = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_DRAFT,
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);

        $this->actingAs($admin)
            ->delete(route('super-admin.academic-terms.destroy', $term))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertModelExists($term);
    }

    public function test_super_admin_can_reopen_latest_archived_term_and_restore_only_its_modules(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $olderTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $olderTerm->update([
            'archived_at' => now()->subMonth(),
            'archived_by' => $superAdmin->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $term->update([
            'activated_at' => now()->subMonth(),
            'activated_by' => $superAdmin->id,
        ]);
        $module = Module::create([
            'title' => 'Foundations',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
        ]);
        $manuallyArchivedAt = now()->subDay();
        $manuallyArchivedModule = Module::create([
            'title' => 'Archived reference',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'archived_at' => $manuallyArchivedAt,
            'archived_by' => $superAdmin->id,
        ]);
        $folder = Topic::create([
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'created_by' => $superAdmin->id,
            'is_folder' => true,
            'name' => 'Current question folder',
        ]);
        $manuallyArchivedFolderAt = now()->subDay();
        $manuallyArchivedFolder = Topic::create([
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'created_by' => $superAdmin->id,
            'is_folder' => true,
            'name' => 'Manually archived question folder',
            'archived_at' => $manuallyArchivedFolderAt,
            'archived_by' => $superAdmin->id,
            'archive_source' => 'manual',
        ]);
        $legacyFolder = Topic::create([
            'course_id' => $course->id,
            'created_by' => $superAdmin->id,
            'is_folder' => true,
            'name' => 'Unassigned legacy question folder',
        ]);
        $subtopic = Subtopic::create([
            'module_id' => $module->id,
            'academic_term_id' => $term->id,
            'title' => 'Core concepts',
        ]);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $session = StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $subtopic->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $enrollment->id,
            'activity_date' => today(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.archive', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $termArchive = $term->fresh();
        $this->assertSame(
            $termArchive->archived_at->toDateTimeString(),
            $folder->fresh()->archived_at->toDateTimeString(),
        );
        $this->assertSame('academic_term', $folder->fresh()->archive_source);
        $this->assertSame(
            $manuallyArchivedFolderAt->toDateTimeString(),
            $manuallyArchivedFolder->fresh()->archived_at->toDateTimeString(),
        );
        $this->assertNull($legacyFolder->fresh()->archived_at);

        $endedAt = $session->fresh()->ended_at;
        $this->get(route('super-admin.academic-terms.index'))
            ->assertSee('Reopen term');

        $this->post(route('super-admin.academic-terms.reopen', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term reopened. Previously ended study sessions remain closed.');

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $term->fresh()->status);
        $this->assertNull($term->fresh()->archived_at);
        $this->assertNull($module->fresh()->archived_at);
        $this->assertNull($folder->fresh()->archived_at);
        $this->assertNull($folder->fresh()->archive_source);
        $this->assertSame(
            $manuallyArchivedAt->toDateTimeString(),
            $manuallyArchivedModule->fresh()->archived_at->toDateTimeString(),
        );
        $this->assertSame(
            $manuallyArchivedFolderAt->toDateTimeString(),
            $manuallyArchivedFolder->fresh()->archived_at->toDateTimeString(),
        );
        $this->assertSame('manual', $manuallyArchivedFolder->fresh()->archive_source);
        $this->assertNull($legacyFolder->fresh()->archived_at);
        $this->assertSame($endedAt->toDateTimeString(), $session->fresh()->ended_at->toDateTimeString());
        $this->assertSame('term_archived', $session->fresh()->pause_reason);
        $this->assertSame(StudentEnrollment::STATUS_ACTIVE, $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->ended_at);
        $this->assertDatabaseCount('student_enrollments', 1);
    }

    public function test_ending_term_completes_enrollments_and_revokes_database_sessions_without_changing_student_accounts(): void
    {
        config(['session.driver' => 'database']);

        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $unrelatedUser = User::factory()->create(['role' => 'student', 'status' => 'approved']);

        DB::table('sessions')->insert([
            [
                'id' => 'ended-term-session-one',
                'user_id' => $student->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'ended-term-session-two',
                'user_id' => $student->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'unrelated-student-session',
                'user_id' => $unrelatedUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
        ]);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.archive', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term ended. New registrations and study credit for it are closed.');

        $this->assertSame(StudentEnrollment::STATUS_COMPLETED, $enrollment->fresh()->status);
        $this->assertSame(
            $term->fresh()->archived_at->toDateTimeString(),
            $enrollment->fresh()->ended_at->toDateTimeString(),
        );
        $this->assertSame('approved', $student->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'ended-term-session-one']);
        $this->assertDatabaseMissing('sessions', ['id' => 'ended-term-session-two']);
        $this->assertDatabaseHas('sessions', ['id' => 'unrelated-student-session']);
    }

    public function test_archived_term_cannot_be_reopened_while_another_term_is_active(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $archivedTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $archivedTerm->update([
            'archived_at' => now()->subDay(),
            'archived_by' => $superAdmin->id,
            'activated_at' => now()->subMonth(),
        ]);
        $activeTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.reopen', $archivedTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'Archive the active term for this college before reopening another term.',
            ]);

        $this->assertSame(AcademicTerm::STATUS_ARCHIVED, $archivedTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $activeTerm->fresh()->status);
    }

    public function test_archived_term_for_a_different_year_cannot_be_reopened_while_another_college_year_is_active(): void
    {
        $computing = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $engineering = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $computingCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $computing->id,
        ]);
        $engineeringCourse = Course::create([
            'name' => 'Civil Engineering',
            'code' => 'CIVIL',
            'department_id' => $engineering->id,
        ]);
        $activeTerm = $this->createTerm($computing, $computingCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $archivedTerm = $this->createTerm($engineering, $engineeringCourse, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $archivedTerm->update([
            'archived_at' => now()->subDay(),
            'archived_by' => $superAdmin->id,
        ]);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.reopen', $archivedTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'End the active academic year before reopening a term for a different year.',
            ]);

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $activeTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ARCHIVED, $archivedTerm->fresh()->status);
        $this->get(route('super-admin.academic-terms.index'))
            ->assertDontSee(route('super-admin.academic-terms.reopen', $archivedTerm));
    }

    public function test_terms_for_the_same_academic_year_can_be_active_in_multiple_colleges(): void
    {
        $computing = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $engineering = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $computingCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $computing->id,
        ]);
        $engineeringCourse = Course::create([
            'name' => 'Civil Engineering',
            'code' => 'CIVIL',
            'department_id' => $engineering->id,
        ]);
        $computingTerm = $this->createTerm($computing, $computingCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $engineeringTerm = $this->createTerm($engineering, $engineeringCourse, '2026-2027', AcademicTerm::STATUS_DRAFT);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.activate', $engineeringTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term activated. Its programs are now available for student registration.');

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $computingTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $engineeringTerm->fresh()->status);
    }

    public function test_term_for_a_different_academic_year_cannot_be_activated_while_another_year_is_active(): void
    {
        $activeDepartment = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $draftDepartment = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $activeCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $activeDepartment->id,
        ]);
        $draftCourse = Course::create([
            'name' => 'Civil Engineering',
            'code' => 'CIVIL',
            'department_id' => $draftDepartment->id,
        ]);
        $activeTerm = $this->createTerm($activeDepartment, $activeCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $draftTerm = $this->createTerm($draftDepartment, $draftCourse, '2027-2028', AcademicTerm::STATUS_DRAFT);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.activate', $draftTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'End the active academic year before activating a term for a different year. This term remains a draft.',
            ]);

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $activeTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_DRAFT, $draftTerm->fresh()->status);

        $this->get(route('super-admin.academic-terms.index'))
            ->assertSee('End 2026-2027 before activating this year.')
            ->assertDontSee(route('super-admin.academic-terms.activate', $draftTerm));
    }

    public function test_super_admin_can_end_one_program_without_ending_the_college_term_or_other_programs(): void
    {
        config(['session.driver' => 'database']);

        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $endedCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $activeCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $term = $this->createTerm($department, $endedCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $term->courses()->attach($activeCourse->id);
        $endedStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $endedCourse->id,
        ]);
        $activeStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $activeCourse->id,
        ]);
        $endedEnrollment = StudentEnrollment::create([
            'user_id' => $endedStudent->id,
            'department_id' => $department->id,
            'course_id' => $endedCourse->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);
        $activeEnrollment = StudentEnrollment::create([
            'user_id' => $activeStudent->id,
            'department_id' => $department->id,
            'course_id' => $activeCourse->id,
            'academic_term_id' => $term->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);
        $endedModule = Module::create([
            'title' => 'Ended Program Module',
            'department_id' => $department->id,
            'course_id' => $endedCourse->id,
            'academic_term_id' => $term->id,
        ]);
        $activeModule = Module::create([
            'title' => 'Active Program Module',
            'department_id' => $department->id,
            'course_id' => $activeCourse->id,
            'academic_term_id' => $term->id,
        ]);
        $endedSubtopic = Subtopic::create([
            'module_id' => $endedModule->id,
            'academic_term_id' => $term->id,
            'title' => 'Ended Program Subtopic',
        ]);
        $activeSubtopic = Subtopic::create([
            'module_id' => $activeModule->id,
            'academic_term_id' => $term->id,
            'title' => 'Active Program Subtopic',
        ]);
        $endedStudySession = StudySession::create([
            'user_id' => $endedStudent->id,
            'module_id' => $endedModule->id,
            'subtopic_id' => $endedSubtopic->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $endedEnrollment->id,
            'activity_date' => now()->toDateString(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);
        $activeStudySession = StudySession::create([
            'user_id' => $activeStudent->id,
            'module_id' => $activeModule->id,
            'subtopic_id' => $activeSubtopic->id,
            'academic_term_id' => $term->id,
            'student_enrollment_id' => $activeEnrollment->id,
            'activity_date' => now()->toDateString(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);
        DB::table('sessions')->insert([
            [
                'id' => 'ended-program-session',
                'user_id' => $endedStudent->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'active-program-session',
                'user_id' => $activeStudent->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
                'payload' => '',
                'last_activity' => now()->timestamp,
            ],
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.programs.end', [
                'academicTerm' => $term,
                'course' => $endedCourse,
            ]))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas(
                'success',
                'Program ended for this academic term. Its student and learning history has been preserved.',
            );

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $term->fresh()->status);
        $this->assertSame([$activeCourse->id], $term->fresh()->activeCourses->modelKeys());
        $this->assertModelExists($endedCourse);
        $this->assertModelExists($endedEnrollment);
        $this->assertSame(StudentEnrollment::STATUS_COMPLETED, $endedEnrollment->fresh()->status);
        $this->assertSame(StudentEnrollment::STATUS_ACTIVE, $activeEnrollment->fresh()->status);
        $this->assertNotNull($endedModule->fresh()->archived_at);
        $this->assertNull($activeModule->fresh()->archived_at);
        $this->assertSame('program_ended', $endedStudySession->fresh()->pause_reason);
        $this->assertNull($activeStudySession->fresh()->ended_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'ended-program-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'active-program-session']);
        $this->assertFalse(Module::forStudent($endedStudent)->exists());
        $this->assertTrue(Module::forStudent($activeStudent)->exists());
        $this->getJson('/api/departments/'.$department->id.'/courses')
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $activeCourse->id]);
        $this->get(route('super-admin.academic-terms.index'))
            ->assertSee('Ended')
            ->assertSee('Active in this term');
    }

    public function test_only_the_most_recently_archived_term_can_be_reopened(): void
    {
        $this->travelTo('2026-12-07 12:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);
        $olderTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $olderTerm->update([
            'archived_at' => now()->subMonth(),
            'archived_by' => $superAdmin->id,
        ]);
        $latestTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ARCHIVED);
        $latestTerm->update([
            'archived_at' => now()->subDay(),
            'archived_by' => $superAdmin->id,
        ]);

        $this->from(route('super-admin.academic-terms.index'))
            ->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.reopen', $olderTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors([
                'academic_term' => 'Only the most recently archived term for this college can be reopened.',
            ]);

        $this->assertSame(AcademicTerm::STATUS_ARCHIVED, $olderTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ARCHIVED, $latestTerm->fresh()->status);
    }

    public function test_activating_a_new_term_archives_old_modules_and_stops_study_sessions(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $oldTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ACTIVE);
        $nextTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_DRAFT);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $otherCourse = Course::create([
            'name' => 'Teaching',
            'code' => 'TEACH',
            'department_id' => $otherDepartment->id,
        ]);
        $otherTerm = $this->createTerm($otherDepartment, $otherCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $module = Module::create([
            'title' => 'Foundations',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
        ]);
        $subtopic = Subtopic::create([
            'module_id' => $module->id,
            'academic_term_id' => $oldTerm->id,
            'title' => 'Core concepts',
        ]);
        $enrollment = StudentEnrollment::create([
            'user_id' => $student->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $session = StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $subtopic->id,
            'academic_term_id' => $oldTerm->id,
            'student_enrollment_id' => $enrollment->id,
            'activity_date' => today(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->from(route('super-admin.academic-terms.index'))
            ->post(route('super-admin.academic-terms.activate', $nextTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHasErrors('academic_term');

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $oldTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_DRAFT, $nextTerm->fresh()->status);

        $this->post(route('super-admin.academic-terms.archive', $oldTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term ended. New registrations and study credit for it are closed.');

        $this->post(route('super-admin.academic-terms.activate', $nextTerm))
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $this->assertSame(AcademicTerm::STATUS_ARCHIVED, $oldTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $nextTerm->fresh()->status);
        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $otherTerm->fresh()->status);
        $this->assertNotNull($module->fresh()->archived_at);
        $this->assertNotNull($session->fresh()->ended_at);
        $this->assertSame('term_archived', $session->fresh()->pause_reason);
        $this->assertDatabaseHas('student_enrollments', [
            'user_id' => $student->id,
            'academic_term_id' => $nextTerm->id,
            'course_id' => $course->id,
        ]);
    }

    public function test_faculty_can_manage_only_assigned_program_modules_and_must_archive_history(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $assignedCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $otherCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $assignedCourse->id,
        ]);
        $module = Module::create([
            'title' => 'Assigned module',
            'department_id' => $department->id,
            'course_id' => $assignedCourse->id,
        ]);
        $foreignModule = Module::create([
            'title' => 'Unassigned module',
            'department_id' => $department->id,
            'course_id' => $otherCourse->id,
        ]);
        $subtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'Study topic']);
        $test = StudentTest::create([
            'title' => 'Historical quiz',
            'department_id' => $department->id,
            'course_id' => $assignedCourse->id,
            'subtopic_id' => $subtopic->id,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.modules.index'))
            ->assertSee($module->title)
            ->assertDontSee($foreignModule->title);

        $this->get(route('admin.modules.show', $foreignModule))->assertNotFound();
        $this->from(route('admin.modules.index'))
            ->delete(route('admin.modules.destroy', $module))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHasErrors('module');
        $this->assertModelExists($test);
        $this->assertModelExists($module);

        $this->post(route('admin.modules.archive', $module))
            ->assertRedirect(route('admin.modules.index'));
        $this->assertNotNull($module->fresh()->archived_at);
    }

    public function test_super_admin_can_oversee_modules_but_cannot_archive_or_copy_them(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $oldTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $module = Module::create([
            'title' => 'Legacy Systems',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->post(route('admin.modules.archive', $module))
            ->assertRedirect(route('super-admin.dashboard'));

        $this->post(route('admin.modules.copy', $module))
            ->assertRedirect(route('super-admin.dashboard'));

        $this->assertNull($module->fresh()->archived_at);
        $this->assertDatabaseCount('modules', 1);
    }

    public function test_faculty_can_filter_archived_modules_by_academic_term(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $oldTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $activeTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $archivedModule = Module::create([
            'title' => 'Archived Networking',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
            'archived_at' => now(),
        ]);
        Module::create([
            'title' => 'Current Networking',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $activeTerm->id,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.modules.index', [
                'status' => 'archived',
                'academic_term_id' => $oldTerm->id,
            ]))
            ->assertSee($archivedModule->title)
            ->assertDontSee('Current Networking')
            ->assertSee('2025-2026')
            ->assertDontSee('Semester');
    }

    public function test_faculty_modules_default_to_latest_year_and_filter_legacy_modules_separately(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $latestTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_DRAFT);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $legacyModule = Module::create([
            'title' => 'Legacy Networking',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $latestTermModule = Module::create([
            'title' => 'Current Networking',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $latestTerm->id,
        ]);

        $defaultResponse = $this->actingAs($faculty)
            ->get(route('admin.modules.index'))
            ->assertSee($latestTermModule->title)
            ->assertSee($legacyModule->title)
            ->assertSee('value="'.$latestTerm->id.'" selected', false)
            ->assertSee('value="legacy"', false)
            ->assertSee('Legacy modules')
            ->assertSee('id="moduleAcademicTerm" name="academic_term_id" class="form-select" onchange="this.form.requestSubmit()"', false)
            ->assertSee('id="moduleStatus" name="status" class="form-select" onchange="this.form.requestSubmit()"', false)
            ->assertDontSee('<option value="all"', false)
            ->assertDontSee('Apply filters')
            ->assertViewHas('selectedAcademicTermId', $latestTerm->id);

        $this->get(route('admin.modules.index', [
            'academic_term_id' => 'legacy',
            'status' => 'active',
        ]))
            ->assertSee($legacyModule->title)
            ->assertDontSee($latestTermModule->title)
            ->assertViewHas('showLegacyModules', true);
    }

    public function test_copying_a_module_duplicates_content_and_files_without_copying_student_history(): void
    {
        Storage::fake('public');

        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $oldTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $activeTerm = $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        Storage::disk('public')->put('modules/logos/original.png', 'module-logo');
        Storage::disk('public')->put('modules/subtopics/original.pdf', 'reviewer-document');
        $sourceModule = Module::create([
            'title' => 'Software Foundations',
            'description' => 'Core concepts',
            'logo_path' => 'modules/logos/original.png',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
            'archived_at' => now(),
        ]);
        $sourceSubtopic = Subtopic::create([
            'module_id' => $sourceModule->id,
            'academic_term_id' => $oldTerm->id,
            'title' => 'Data Structures',
            'description' => 'Foundational structures',
            'file_path' => 'modules/subtopics/original.pdf',
            'extracted_text' => 'Extracted reviewer content',
            'text_extraction_status' => Subtopic::TEXT_EXTRACTION_COMPLETED,
            'created_by' => $faculty->id,
        ]);
        $sourceTest = StudentTest::create([
            'title' => 'Data Structures - Review Quiz',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
            'subtopic_id' => $sourceSubtopic->id,
        ]);
        $sourceResult = Result::create([
            'user_id' => $student->id,
            'test_id' => $sourceTest->id,
            'academic_term_id' => $oldTerm->id,
            'score' => 1,
            'total_questions' => 1,
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.modules.copy', $sourceModule))
            ->assertRedirect(route('admin.modules.index', ['course_id' => $course->id]))
            ->assertSessionHas('success');

        $copiedModule = Module::query()
            ->where('title', $sourceModule->title)
            ->where('academic_term_id', $activeTerm->id)
            ->firstOrFail();
        $copiedSubtopic = Subtopic::query()
            ->where('module_id', $copiedModule->id)
            ->sole();

        $this->assertNotSame($sourceModule->id, $copiedModule->id);
        $this->assertNotSame($sourceSubtopic->id, $copiedSubtopic->id);
        $this->assertNotSame($sourceModule->logo_path, $copiedModule->logo_path);
        $this->assertNotSame($sourceSubtopic->file_path, $copiedSubtopic->file_path);
        $this->assertSame('Extracted reviewer content', $copiedSubtopic->extracted_text);
        Storage::disk('public')->assertExists($copiedModule->logo_path);
        Storage::disk('public')->assertExists($copiedSubtopic->file_path);
        $this->assertSame('module-logo', Storage::disk('public')->get($copiedModule->logo_path));
        $this->assertSame('reviewer-document', Storage::disk('public')->get($copiedSubtopic->file_path));
        $this->assertModelExists($sourceTest);
        $this->assertModelExists($sourceResult);
        $this->assertDatabaseMissing('tests', ['subtopic_id' => $copiedSubtopic->id]);
        $this->assertDatabaseMissing('results', ['test_id' => $sourceTest->id, 'academic_term_id' => $activeTerm->id]);
        $this->assertDatabaseMissing('study_sessions', ['module_id' => $copiedModule->id]);
    }

    public function test_faculty_cannot_copy_a_module_into_a_program_not_offered_in_the_active_term(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $offeredCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $unofferedCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $oldTerm = $this->createTerm($department, $unofferedCourse, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $this->createTerm($department, $offeredCourse, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $unofferedCourse->id,
        ]);
        $otherFaculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $offeredCourse->id,
        ]);
        $sourceModule = Module::create([
            'title' => 'Legacy Systems',
            'department_id' => $department->id,
            'course_id' => $unofferedCourse->id,
            'academic_term_id' => $oldTerm->id,
            'archived_at' => now(),
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.modules.copy', $sourceModule))
            ->assertNotFound();

        $this->actingAs($otherFaculty)
            ->post(route('admin.modules.copy', $sourceModule))
            ->assertNotFound();

        $this->assertDatabaseMissing('modules', [
            'title' => $sourceModule->title,
            'academic_term_id' => AcademicTerm::query()->where('status', AcademicTerm::STATUS_ACTIVE)->value('id'),
        ]);
    }

    public function test_failed_module_file_copy_cleans_up_partial_files_and_creates_no_module(): void
    {
        Storage::fake('public');

        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $oldTerm = $this->createTerm($department, $course, '2025-2026', AcademicTerm::STATUS_ARCHIVED);
        $this->createTerm($department, $course, '2026-2027', AcademicTerm::STATUS_ACTIVE);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        Storage::disk('public')->put('modules/logos/original.png', 'module-logo');
        $sourceModule = Module::create([
            'title' => 'Software Foundations',
            'logo_path' => 'modules/logos/original.png',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $oldTerm->id,
            'archived_at' => now(),
        ]);
        Subtopic::create([
            'module_id' => $sourceModule->id,
            'academic_term_id' => $oldTerm->id,
            'title' => 'Missing reviewer',
            'file_path' => 'modules/subtopics/missing.pdf',
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.modules.copy', $sourceModule))
            ->assertSessionHasErrors('module');

        $this->assertDatabaseCount('modules', 1);
        $this->assertSame([], Storage::disk('public')->allFiles('modules/logos/copies'));
        $this->assertDatabaseMissing('modules', [
            'title' => $sourceModule->title,
            'academic_term_id' => AcademicTerm::query()->where('status', AcademicTerm::STATUS_ACTIVE)->value('id'),
        ]);
    }

    private function createTerm(
        Department $department,
        Course $course,
        string $academicYear,
        string $status,
    ): AcademicTerm {
        $term = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => $academicYear,
            'status' => $status,
        ]);
        $term->courses()->attach($course->id);

        return $term;
    }
}
