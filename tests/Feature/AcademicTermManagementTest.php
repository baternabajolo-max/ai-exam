<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Department;
use App\Models\Module;
use App\Models\Result;
use App\Models\StudentEnrollment;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\Test as StudentTest;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
        $offeredStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $offeredCourse->id,
        ]);
        $unofferedStudent = User::factory()->create([
            'role' => 'student',
            'status' => 'approved',
            'department_id' => $department->id,
            'course_id' => $unofferedCourse->id,
        ]);
        $superAdmin = User::factory()->create(['role' => 'super-admin']);

        $this->actingAs($superAdmin)
            ->post(route('super-admin.academic-terms.store'), [
                'department_id' => $department->id,
                'academic_year' => '2026-2027',
                'starts_on' => '2026-08-01',
                'ends_on' => '2026-12-20',
                'course_ids' => [$offeredCourse->id],
            ])
            ->assertRedirect(route('super-admin.academic-terms.index'));

        $term = AcademicTerm::query()->sole();
        $this->assertSame(AcademicTerm::STATUS_DRAFT, $term->status);
        $this->assertDatabaseHas('academic_term_courses', [
            'academic_term_id' => $term->id,
            'course_id' => $offeredCourse->id,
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
            'status' => StudentEnrollment::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseMissing('student_enrollments', [
            'user_id' => $unofferedStudent->id,
            'academic_term_id' => $term->id,
        ]);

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
            ->assertSee('Software Engineering')
            ->assertSee('Start with a draft. Review its program offering before activation.')
            ->assertSee('data-college-tab', false)
            ->assertSee('Starts On')
            ->assertSee('Ends On')
            ->assertSee('name="academic_year"', false)
            ->assertDontSee('name="semester"', false);

        $this->assertSame(2, preg_match_all('/<input\b(?=[^>]*\bname="course_ids\[\]")/s', $response->getContent()));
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

        $endedAt = $session->fresh()->ended_at;
        $this->get(route('super-admin.academic-terms.index'))
            ->assertSee('Reopen term');

        $this->post(route('super-admin.academic-terms.reopen', $term))
            ->assertRedirect(route('super-admin.academic-terms.index'))
            ->assertSessionHas('success', 'Academic term reopened. Previously ended study sessions remain closed.');

        $this->assertSame(AcademicTerm::STATUS_ACTIVE, $term->fresh()->status);
        $this->assertNull($term->fresh()->archived_at);
        $this->assertNull($module->fresh()->archived_at);
        $this->assertSame(
            $manuallyArchivedAt->toDateTimeString(),
            $manuallyArchivedModule->fresh()->archived_at->toDateTimeString(),
        );
        $this->assertSame($endedAt->toDateTimeString(), $session->fresh()->ended_at->toDateTimeString());
        $this->assertSame('term_archived', $session->fresh()->pause_reason);
        $this->assertDatabaseCount('student_enrollments', 1);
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
            ->post(route('super-admin.academic-terms.activate', $nextTerm))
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
