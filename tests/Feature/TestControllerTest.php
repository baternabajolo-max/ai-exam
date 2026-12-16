<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Major;
use App\Models\Question;
use App\Models\QuestionBankItem;
use App\Models\Result;
use App\Models\Test as Exam;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\FacultyExamApprovalDecisionNotification;
use App\Notifications\FacultyExamApprovalRequestedNotification;
use App\Services\AiService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class TestControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_exam_builder_disables_program_selection_until_a_college_is_selected(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);

        $response = $this->actingAs($admin)
            ->get(route('super-admin.tests.create'))
            ->assertSee('id="exam-department"', false)
            ->assertSee('name="department_id"', false)
            ->assertSee('Choose a college')
            ->assertSee('id="exam-course"', false)
            ->assertSee('Choose a college first')
            ->assertDontSee($course->name);

        $this->assertSame(
            1,
            preg_match('/<select(?=[^>]*\bid="exam-course")(?=[^>]*\bdisabled\b)[^>]*>/', $response->getContent()),
        );
    }

    public function test_admin_can_assign_an_exam_to_a_program_major_and_cannot_use_another_programs_major(): void
    {
        $department = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $department->id,
        ]);
        $otherCourse = Course::create([
            'name' => 'Elementary Education',
            'code' => 'BEED',
            'department_id' => $department->id,
        ]);
        $major = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $otherMajor = Major::create(['course_id' => $otherCourse->id, 'name' => 'General Education']);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $admin->id,
            'question' => 'Which language is studied?',
            'options' => ['English', 'French', 'Spanish', 'German'],
            'correct_answer' => 'English',
            'is_active' => true,
        ]);
        $examData = [
            'course_id' => $course->id,
            'title' => 'English Major Assessment',
            'available_from' => now()->addDay()->toDateTimeLocalString(),
            'time_limit' => 60,
            'question_bank_item_ids' => [$item->id],
        ];

        $this->actingAs($admin)
            ->post(route('super-admin.tests.store-manual'), [
                ...$examData,
                'major_id' => $major->id,
            ])
            ->assertRedirect(route('super-admin.tests.index'));

        $this->assertDatabaseHas('tests', [
            'title' => 'English Major Assessment',
            'course_id' => $course->id,
            'major_id' => $major->id,
        ]);

        $this->post(route('super-admin.tests.store-manual'), [
            ...$examData,
            'title' => 'Invalid Major Assessment',
            'major_id' => $otherMajor->id,
        ])->assertNotFound();

        $this->assertDatabaseMissing('tests', ['title' => 'Invalid Major Assessment']);
    }

    public function test_major_exam_requires_a_major_and_can_use_program_wide_and_matching_questions(): void
    {
        $department = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $department->id,
        ]);
        $english = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $mathematics = Major::create(['course_id' => $course->id, 'name' => 'Mathematics']);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $sharedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'question' => 'Which skill is shared?',
            'options' => ['Reading', 'French', 'Spanish', 'German'],
            'correct_answer' => 'Reading',
            'is_active' => true,
        ]);
        $englishItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'major_id' => $english->id,
            'question' => 'Which English topic is taught?',
            'options' => ['Literature', 'Algebra', 'Geometry', 'Physics'],
            'correct_answer' => 'Literature',
            'is_active' => true,
        ]);
        $mathItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'major_id' => $mathematics->id,
            'question' => 'Which mathematics topic is taught?',
            'options' => ['Algebra', 'Literature', 'Poetry', 'Grammar'],
            'correct_answer' => 'Algebra',
            'is_active' => true,
        ]);
        $examPayload = [
            'course_id' => $course->id,
            'major_id' => $english->id,
            'title' => 'English Major Assessment',
            'available_from' => now()->addDay()->toDateTimeLocalString(),
            'time_limit' => 60,
            'question_bank_item_ids' => [$sharedItem->id, $englishItem->id],
        ];

        $this->actingAs($admin)
            ->get(route('super-admin.tests.create', ['course_id' => $course->id]))
            ->assertSee('data-major-id="'.$english->id.'"', false)
            ->assertSee('data-major-id="'.$mathematics->id.'"', false)
            ->assertSee('Choose a major')
            ->assertDontSee('Shared exam for all majors')
            ->assertSee('option.dataset.majorId === majorSelect.value', false);

        $this->post(route('super-admin.tests.store-manual'), [
            ...$examPayload,
            'major_id' => null,
            'title' => 'Unscoped Assessment',
        ])->assertSessionHasErrors('major_id');

        $this->assertDatabaseMissing('tests', ['title' => 'Unscoped Assessment']);

        $this->post(route('super-admin.tests.store-manual'), $examPayload)
            ->assertRedirect(route('super-admin.tests.index'));

        $this->assertDatabaseHas('tests', [
            'title' => 'English Major Assessment',
            'major_id' => $english->id,
        ]);
        $this->assertDatabaseCount('questions', 2);

        $this->post(route('super-admin.tests.store-manual'), [
            ...$examPayload,
            'title' => 'Mixed Major Assessment',
            'question_bank_item_ids' => [$mathItem->id],
        ])->assertNotFound();

        $this->assertDatabaseMissing('tests', ['title' => 'Mixed Major Assessment']);
    }

    public function test_exam_builder_shows_only_programs_in_the_selected_college(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $major = Major::create(['course_id' => $course->id, 'name' => 'Information Security']);
        $courseWithoutMajors = Course::create(['name' => 'General Studies', 'code' => 'GEN', 'department_id' => $department->id]);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $otherCourse = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $otherMajor = Major::create(['course_id' => $otherCourse->id, 'name' => 'Early Childhood']);
        $admin = User::factory()->create(['role' => 'super-admin']);

        $response = $this->actingAs($admin)
            ->get(route('super-admin.tests.create', ['department_id' => $department->id]))
            ->assertSee('id="exam-course"', false)
            ->assertSee('value="'.$course->id.':'.$major->id.'"', false)
            ->assertSee($course->name.' — '.$major->name)
            ->assertSee($course->name)
            ->assertSee('<option value="'.$courseWithoutMajors->id.'"', false)
            ->assertSee($courseWithoutMajors->name)
            ->assertDontSee($otherCourse->name)
            ->assertSee('flex: 0 0 17rem;', false)
            ->assertSee('text-overflow: ellipsis;', false)
            ->assertViewHas('courses', fn ($courses): bool => $courses->count() === 2
                && $courses->contains('id', $course->id)
                && $courses->contains('id', $courseWithoutMajors->id))
            ->assertViewHas('selectedDepartmentId', $department->id);

        preg_match(
            '/<select(?=[^>]*id="exam-course")[^>]*>(.*?)<\/select>/s',
            $response->getContent(),
            $examCourseSelect,
        );
        $this->assertSame(2, count($examCourseSelect));
        $this->assertSame(
            0,
            preg_match('/<option\s+value="'.$course->id.'"(?:\s|>)/', $examCourseSelect[1]),
        );

        $majorSelectionResponse = $this->get(route('super-admin.tests.create', [
            'department_id' => $department->id,
            'program_scope' => $course->id.':'.$major->id,
        ]))
            ->assertViewHas('selectedCourseId', $course->id)
            ->assertViewHas('selectedMajorId', $major->id);
        $this->assertSame(
            1,
            preg_match(
                '/<option(?=[^>]*value="'.$course->id.':'.$major->id.'")(?=[^>]*selected)[^>]*>/s',
                $majorSelectionResponse->getContent(),
            ),
        );
        $this->assertSame(
            1,
            preg_match(
                '/<option(?=[^>]*value="'.$major->id.'")(?=[^>]*selected)[^>]*>/s',
                $majorSelectionResponse->getContent(),
            ),
        );

        $this->get(route('super-admin.tests.create', [
            'department_id' => $department->id,
            'program_scope' => $otherCourse->id.':'.$otherMajor->id,
        ]))->assertNotFound();

        $this->assertSame(
            0,
            preg_match('/<select(?=[^>]*\bid="exam-course")(?=[^>]*\bdisabled\b)[^>]*>/', $response->getContent()),
        );
    }

    public function test_admin_selects_a_program_before_opening_the_examination_modal(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'What protects web traffic?',
            'options' => ['HTTPS', 'FTP', 'SMTP', 'HTTP'],
            'correct_answer' => 'HTTPS',
            'topic' => 'Network security',
            'difficulty' => 'moderate',
        ]);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Which protocol provides a secure transport channel?',
            'options' => ['TLS', 'FTP', 'SMTP', 'HTTP'],
            'correct_answer' => 'TLS',
            'topic' => 'Network security',
            'difficulty' => 'easy',
        ]);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Which protocol transfers web pages?',
            'options' => ['HTTP', 'FTP', 'SMTP', 'DNS'],
            'correct_answer' => 'HTTP',
            'topic' => 'Web protocols',
            'difficulty' => 'hard',
        ]);

        $this->actingAs($admin)
            ->get(route('super-admin.tests.create', ['course_id' => $course->id]))
            ->assertSee('data-bs-target="#createExamModal"', false)
            ->assertSee('id="createExamModal"', false)
            ->assertSee('name="title"', false)
            ->assertSee('exam-builder__question-picker', false)
            ->assertSee('name="question_bank_item_ids[]"', false)
            ->assertSee('id="auto-pick-topic"', false)
            ->assertSee('id="auto-pick-difficulty"', false)
            ->assertSee('id="auto-pick-count"', false)
            ->assertSee('exam-builder__pool-summary', false)
            ->assertSee('Total Available')
            ->assertSee('3 questions')
            ->assertSee('across 2 topics')
            ->assertSee('Difficulty Breakdown')
            ->assertSee('1 Easy · 1 Moderate · 1 Hard')
            ->assertSee('exam-builder__pool-difficulty--easy', false)
            ->assertSee('exam-builder__pool-difficulty--moderate', false)
            ->assertSee('exam-builder__pool-difficulty--hard', false)
            ->assertSee('Selected for Exam')
            ->assertSee('id="modal-selected-question-count"', false)
            ->assertSee('id="modal-selected-question-breakdown"', false)
            ->assertSee('0 selected')
            ->assertSee('for="auto-pick-topic"', false)
            ->assertSee('Question Bank')
            ->assertSee('Choose Bank')
            ->assertDontSee('All Topics')
            ->assertSee('Network security (2 items)')
            ->assertSee('Web protocols (1 item)')
            ->assertSee('Auto-Pick')
            ->assertSee('Clear selection')
            ->assertDontSee('exam-builder__step-nav', false)
            ->assertDontSee('Subject or topic')
            ->assertDontSee('name="topic"', false)
            ->assertDontSee('name="question_count"', false)
            ->assertSee(e($faculty->name)."'s bank", false)
            ->assertSee($faculty->name);
    }

    public function test_faculty_cannot_generate_questions_for_an_unassigned_program(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $assignedCourse = Course::create([
            'name' => 'Software Engineering',
            'code' => 'SE',
            'department_id' => $department->id,
        ]);
        $unassignedCourse = Course::create([
            'name' => 'Information Systems',
            'code' => 'IS',
            'department_id' => $department->id,
        ]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $assignedCourse->id,
        ]);
        $this->mock(AiService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('generateTestQuestions');
        });

        $this->actingAs($faculty)
            ->post(route('admin.tests.store'), [
                'course_id' => $unassignedCourse->id,
                'title' => 'Network Security',
                'topic' => 'Network security',
                'question_count' => 5,
                'difficulty' => 'medium',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('question_bank_items', 0);
    }

    public function test_faculty_can_prepare_an_exam_from_assigned_programs_in_their_college(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $anotherSameCollegeCourse = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $otherCourse = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $faculty->handledCourses()->attach($anotherSameCollegeCourse->id);
        $otherFaculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $ownItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question from my bank?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);
        $sharedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $otherFaculty->id,
            'question' => 'Question from another Faculty bank?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'B',
        ]);
        QuestionBankItem::create([
            'course_id' => $otherCourse->id,
            'author_id' => $otherFaculty->id,
            'question' => 'Question from another college?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'C',
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', ['course_id' => $course->id]))
            ->assertSee('action="'.route('admin.tests.create').'"', false)
            ->assertSee('id="exam-course-form"', false)
            ->assertDontSee('id="exam-department"', false)
            ->assertDontSee('name="department_id"', false)
            ->assertSee($anotherSameCollegeCourse->name)
            ->assertDontSee('Load questions')
            ->assertSee('Create examination')
            ->assertSee(route('admin.tests.store-manual'), false)
            ->assertSee('2 questions available to choose')
            ->assertSee('exam-builder__question-picker', false)
            ->assertSee('exam-builder__pool-summary', false)
            ->assertSee('Selected for Exam')
            ->assertSee('name="question_bank_item_ids[]"', false)
            ->assertSee('id="auto-pick-topic"', false)
            ->assertSee('Auto-Pick')
            ->assertDontSee('exam-builder__step-nav', false)
            ->assertDontSee('Subject or topic')
            ->assertSee($ownItem->question)
            ->assertSee($sharedItem->question)
            ->assertDontSee('Question from another college?')
            ->assertSee('Suggestion: schedule at least two days ahead')
            ->assertSee('Requires Admin approval')
            ->assertSee('Submit for approval')
            ->assertSee('Students can access it after Admin approval.')
            ->assertSee('id="available-until"', false)
            ->assertSee('The closing date and time must be after the start date and time.');

        $this->get(route('admin.tests.create', ['course_id' => $otherCourse->id]))
            ->assertNotFound();
        $this->get(route('admin.tests.create', ['course_id' => $anotherSameCollegeCourse->id]))
            ->assertSee($anotherSameCollegeCourse->name)
            ->assertViewHas('selectedCourseId', $anotherSameCollegeCourse->id);
    }

    public function test_faculty_program_major_selection_scopes_questions_and_rejects_unassigned_programs(): void
    {
        $department = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $department->id,
        ]);
        $unassignedCourse = Course::create([
            'name' => 'Elementary Education',
            'code' => 'BEED',
            'department_id' => $department->id,
        ]);
        $english = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $mathematics = Major::create(['course_id' => $course->id, 'name' => 'Mathematics']);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $sharedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question shared across majors?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);
        $englishItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'major_id' => $english->id,
            'author_id' => $faculty->id,
            'question' => 'English major question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'B',
        ]);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'major_id' => $mathematics->id,
            'author_id' => $faculty->id,
            'question' => 'Mathematics major question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'C',
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', [
                'program_scope' => $course->id.':'.$english->id,
            ]))
            ->assertSee('name="program_scope"', false)
            ->assertSee($course->name.' — '.$english->name)
            ->assertSee($course->name.' — '.$mathematics->name)
            ->assertSee('name="major_id" value="'.$english->id.'"', false)
            ->assertDontSee('id="exam-major"', false)
            ->assertSee($sharedItem->question)
            ->assertSee($englishItem->question)
            ->assertDontSee('Mathematics major question?')
            ->assertViewHas('selectedCourseId', $course->id)
            ->assertViewHas('selectedMajorId', $english->id);

        $this->get(route('admin.tests.create', [
            'program_scope' => $unassignedCourse->id,
        ]))->assertNotFound();
    }

    public function test_disabled_question_bank_items_are_hidden_and_rejected_when_creating_exams(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $activeItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Enabled question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);
        $disabledItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Disabled question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
            'is_active' => false,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', ['course_id' => $course->id]))
            ->assertSee($activeItem->question)
            ->assertDontSee($disabledItem->question)
            ->assertSee('1 question available to choose');

        $this->from(route('admin.tests.create', ['course_id' => $course->id]))
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Exam with disabled question',
                'topic' => 'Topic',
                'available_from' => now()->addDay()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$disabledItem->id],
            ])
            ->assertSessionHasErrors([
                'question_bank_item_ids' => 'One or more selected questions are disabled or archived and cannot be added to an examination.',
            ]);

        $this->assertDatabaseMissing('tests', ['title' => 'Exam with disabled question']);
    }

    public function test_archived_questions_are_not_available_for_new_exams(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $archivedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Archived question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
            'archived_at' => now()->subYear(),
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', ['course_id' => $course->id]))
            ->assertDontSee($archivedItem->question);

        $this->from(route('admin.tests.create', ['course_id' => $course->id]))
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Exam with archived question',
                'topic' => 'Topic',
                'available_from' => now()->addDay()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$archivedItem->id],
            ])
            ->assertSessionHasErrors([
                'question_bank_item_ids' => 'One or more selected questions are disabled or archived and cannot be added to an examination.',
            ]);

        $this->assertDatabaseMissing('tests', ['title' => 'Exam with archived question']);
    }

    public function test_questions_in_archived_folders_are_not_available_for_new_exams(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $topic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_folder' => true,
            'name' => 'Archived folder',
            'archived_at' => now()->subDay(),
            'archived_by' => $faculty->id,
            'archive_source' => 'manual',
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'author_id' => $faculty->id,
            'question' => 'Question in archived folder?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
            'topic' => $topic->name,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', ['course_id' => $course->id]))
            ->assertDontSee($item->question);

        $this->from(route('admin.tests.create', ['course_id' => $course->id]))
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Exam with archived folder question',
                'topic' => 'Topic',
                'available_from' => now()->addDay()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertSessionHasErrors([
                'question_bank_item_ids' => 'One or more selected questions are disabled or archived and cannot be added to an examination.',
            ]);

        $this->assertDatabaseMissing('tests', ['title' => 'Exam with archived folder question']);
    }

    public function test_archived_questions_already_in_an_exam_remain_available_when_editing_it(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $topic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_folder' => true,
            'name' => 'Archived folder',
            'archived_at' => now()->subDay(),
            'archived_by' => $faculty->id,
            'archive_source' => 'manual',
        ]);
        $archivedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'author_id' => $faculty->id,
            'question' => 'Question retained in this exam?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
            'topic' => $topic->name,
        ]);
        $exam = Exam::create([
            'title' => 'Existing exam',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
            'reviewed_by' => $admin->id,
            'available_from' => now()->addHours(2),
            'available_until' => now()->addDay(),
            'time_limit' => 60,
        ]);
        Question::create([
            'test_id' => $exam->id,
            'question_bank_item_id' => $archivedItem->id,
            'topic_id' => $topic->id,
            'question' => $archivedItem->question,
            'options' => $archivedItem->options,
            'correct_answer' => $archivedItem->correct_answer,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.edit', $exam))
            ->assertSee($archivedItem->question);
    }

    public function test_faculty_can_submit_an_exam_only_for_assigned_programs(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $anotherCourse = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question in my assigned program?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);
        $unassignedItem = QuestionBankItem::create([
            'course_id' => $anotherCourse->id,
            'author_id' => $faculty->id,
            'question' => 'Question in an unassigned program?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Assigned program exam',
                'topic' => 'Topic',
                'available_from' => now()->addDay()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Examination request submitted for Admin approval.');

        $this->assertDatabaseHas('tests', [
            'title' => 'Assigned program exam',
            'course_id' => $course->id,
        ]);

        $this->post(route('admin.tests.store-manual'), [
            'course_id' => $anotherCourse->id,
            'title' => 'Unassigned program exam',
            'topic' => 'Topic',
            'available_from' => now()->addDay()->toDateTimeLocalString(),
            'time_limit' => 60,
            'question_count' => 1,
            'question_bank_item_ids' => [$unassignedItem->id],
        ])->assertNotFound();
        $this->assertDatabaseMissing('tests', ['title' => 'Unassigned program exam']);
    }

    public function test_faculty_cannot_submit_an_exam_for_a_program_outside_their_college(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $faculty->handledCourses()->attach($course);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question outside the college?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);
        $exam = Exam::create([
            'title' => 'Outside college future exam',
            'topic' => 'Topic',
            'department_id' => $otherDepartment->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'available_from' => now()->addDay(),
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Outside college exam',
                'topic' => 'Topic',
                'available_from' => now()->addDay()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertNotFound();

        $this->get(route('admin.tests.print', $exam))->assertNotFound();
        $this->get(route('admin.tests.edit', $exam))->assertNotFound();
        $this->assertDatabaseMissing('tests', ['title' => 'Outside college exam']);
    }

    public function test_faculty_exam_list_is_scoped_and_filtered_by_assigned_program(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $firstCourse = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $secondCourse = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $thirdCourse = Course::create(['name' => 'Information Systems', 'code' => 'IS', 'department_id' => $department->id]);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $otherCourse = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $firstCourse->id,
        ]);
        $faculty->handledCourses()->attach([$secondCourse->id, $thirdCourse->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);

        foreach (range(1, 11) as $examNumber) {
            Exam::create([
                'title' => "Software Engineering exam {$examNumber}",
                'topic' => 'Topic',
                'department_id' => $department->id,
                'course_id' => $firstCourse->id,
                'created_by' => $faculty->id,
                'is_general' => false,
                'is_scheduled_exam' => true,
                'is_published' => false,
                'approval_status' => Exam::APPROVAL_STATUS_PENDING,
                'available_from' => now()->addHours($examNumber),
            ]);
        }
        Exam::create([
            'title' => 'Computer Science exam',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $secondCourse->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'available_from' => now()->addDay(),
        ]);
        Exam::create([
            'title' => 'Information Systems exam',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $thirdCourse->id,
            'created_by' => $admin->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
            'available_from' => now()->addDay(),
        ]);
        Exam::create([
            'title' => 'Other college exam',
            'topic' => 'Topic',
            'department_id' => $otherDepartment->id,
            'course_id' => $otherCourse->id,
            'created_by' => $admin->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
            'available_from' => now()->addDay(),
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('Software Engineering exam 11')
            ->assertDontSee('Computer Science exam')
            ->assertDontSee('Information Systems exam')
            ->assertDontSee('Program: Software Engineering')
            ->assertDontSee('Other college exam')
            ->assertDontSee('College: Computing')
            ->assertSee('All assigned programs')
            ->assertSee(route('admin.tests.index', ['view_all' => 1]), false);

        $this->get(route('admin.tests.index', ['view_all' => 1]))
            ->assertSee('Computer Science exam')
            ->assertSee('Information Systems exam')
            ->assertDontSee('Program: Computer Science')
            ->assertDontSee('Program: Information Systems')
            ->assertDontSee('College: Computing');

        $this->get(route('admin.tests.index', ['program_scope' => (string) $firstCourse->id]))
            ->assertSee('Software Engineering exam 11')
            ->assertDontSee('Computer Science exam')
            ->assertDontSee('Information Systems exam')
            ->assertDontSee('Other college exam')
            ->assertSee(e(route('admin.tests.index', ['view_all' => 1, 'program_scope' => (string) $firstCourse->id])), false)
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 11 && $tests->count() === 10);

        $this->get(route('admin.tests.index', ['program_scope' => (string) $thirdCourse->id]))
            ->assertSee('Information Systems exam')
            ->assertDontSee('Software Engineering exam 1')
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 1);
    }

    public function test_super_admin_exam_schedule_orders_exams_by_college_and_program(): void
    {
        $computing = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $softwareEngineering = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $computing->id]);
        $computerScience = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $computing->id]);
        $education = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $teaching = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $education->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);

        foreach ([
            [$computing, $softwareEngineering, 'Computing examination'],
            [$computing, $computerScience, 'Computer Science examination'],
            [$education, $teaching, 'Education examination'],
        ] as [$department, $course, $title]) {
            Exam::create([
                'title' => $title,
                'topic' => 'Topic',
                'department_id' => $department->id,
                'course_id' => $course->id,
                'created_by' => $admin->id,
                'is_general' => false,
                'is_scheduled_exam' => true,
                'is_published' => true,
                'available_from' => now()->addDay(),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertDontSee('College:')
            ->assertDontSee('Program:')
            ->assertViewHas('tests', fn ($tests): bool => $tests->getCollection()->pluck('title')->all() === [
                'Computing examination',
                'Computer Science examination',
                'Education examination',
            ]);
    }

    public function test_super_admin_can_filter_exams_by_college_then_program(): void
    {
        $computing = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $softwareEngineering = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $computing->id]);
        $english = Major::create(['course_id' => $softwareEngineering->id, 'name' => 'English']);
        $mathematics = Major::create(['course_id' => $softwareEngineering->id, 'name' => 'Mathematics']);
        $computerScience = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $computing->id]);
        $education = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $teaching = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $education->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);

        foreach ([
            [$computing, $softwareEngineering, 'Software Engineering English examination', $english->id],
            [$computing, $softwareEngineering, 'Software Engineering Mathematics examination', $mathematics->id],
            [$computing, $computerScience, 'Computer Science examination', null],
            [$education, $teaching, 'Teaching examination', null],
        ] as [$department, $course, $title, $majorId]) {
            Exam::create([
                'title' => $title,
                'topic' => 'Topic',
                'department_id' => $department->id,
                'course_id' => $course->id,
                'major_id' => $majorId,
                'created_by' => $admin->id,
                'is_general' => false,
                'is_scheduled_exam' => true,
                'is_published' => true,
                'available_from' => now()->addDay(),
            ]);
        }

        $unfilteredResponse = $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertSee('id="exam-college-filter"', false)
            ->assertSee('id="exam-program-filter"', false)
            ->assertSee('All colleges')
            ->assertSee('Choose a college first')
            ->assertDontSee('Software Engineering — English</option>', false)
            ->assertDontSee('All major scopes')
            ->assertDontSee('Shared</option>', false);

        $this->assertSame(
            1,
            preg_match('/<select(?=[^>]*\bid="exam-program-filter")(?=[^>]*\bdisabled\b)[^>]*>/', $unfilteredResponse->getContent()),
        );

        $collegeResponse = $this->get(route('super-admin.tests.index', ['department_id' => $computing->id]))
            ->assertSee('Software Engineering — English</option>', false)
            ->assertSee('Software Engineering — Mathematics</option>', false)
            ->assertSee('Computer Science</option>', false)
            ->assertDontSee('Teaching</option>', false)
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 3);

        $this->assertSame(
            0,
            preg_match('/<select(?=[^>]*\bid="exam-program-filter")(?=[^>]*\bdisabled\b)[^>]*>/', $collegeResponse->getContent()),
        );

        $this->get(route('super-admin.tests.index', [
            'department_id' => $computing->id,
            'program_scope' => $softwareEngineering->id.':'.$english->id,
        ]))
            ->assertSee('Software Engineering English examination')
            ->assertDontSee('Software Engineering Mathematics examination')
            ->assertDontSee('Computer Science examination')
            ->assertDontSee('Teaching examination')
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 1);

        $this->get(route('super-admin.tests.index', ['program_scope' => $softwareEngineering->id.':'.$english->id]))
            ->assertNotFound();

        $this->get(route('super-admin.tests.index', [
            'department_id' => $education->id,
            'program_scope' => $softwareEngineering->id.':'.$english->id,
        ]))
            ->assertNotFound();

        $this->get(route('super-admin.tests.index', [
            'department_id' => $computing->id,
            'program_scope' => (string) $computerScience->id,
        ]))
            ->assertSee('Computer Science examination')
            ->assertDontSee('Software Engineering English examination')
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 1);
    }

    public function test_faculty_can_filter_exams_by_program_and_major_in_one_filter(): void
    {
        $department = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create([
            'name' => 'Secondary Education',
            'code' => 'BSED',
            'department_id' => $department->id,
        ]);
        $english = Major::create(['course_id' => $course->id, 'name' => 'English']);
        $mathematics = Major::create(['course_id' => $course->id, 'name' => 'Mathematics']);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);

        foreach ([
            [$english, 'English examination'],
            [$mathematics, 'Mathematics examination'],
        ] as [$major, $title]) {
            Exam::create([
                'title' => $title,
                'topic' => 'Topic',
                'department_id' => $department->id,
                'course_id' => $course->id,
                'major_id' => $major->id,
                'created_by' => $faculty->id,
                'is_general' => false,
                'is_scheduled_exam' => true,
                'is_published' => true,
                'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
                'available_from' => now()->addDay(),
            ]);
        }

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('Secondary Education — English</option>', false)
            ->assertSee('Secondary Education — Mathematics</option>', false)
            ->assertDontSee('All major scopes')
            ->assertDontSee('Shared</option>', false);

        $this->get(route('admin.tests.index', [
            'program_scope' => $course->id.':'.$english->id,
        ]))
            ->assertSee('English examination')
            ->assertDontSee('Mathematics examination')
            ->assertViewHas('tests', fn ($tests): bool => $tests->total() === 1);
    }

    public function test_faculty_submits_an_exam_using_another_facultys_question_as_a_pending_read_only_snapshot(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $questionOwner = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $topic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $questionOwner->id,
            'name' => 'Shared questions',
        ]);
        $sharedItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'author_id' => $questionOwner->id,
            'question' => 'Can the Faculty reuse this question?',
            'options' => ['Yes', 'No', 'Maybe', 'Not sure'],
            'correct_answer' => 'Yes',
            'topic' => 'Shared questions',
            'image_path' => 'question-bank-images/shared-equation.png',
            'difficulty' => 'hard',
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Faculty examination request',
                'topic' => 'Shared questions',
                'available_from' => '2026-03-20T10:30',
                'available_until' => '2026-03-20T13:00',
                'time_limit' => 60,
                'question_count' => '1',
                'question_bank_item_ids' => [$sharedItem->id],
            ])
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Examination request submitted for Admin approval.');

        $exam = Exam::query()->where('title', 'Faculty examination request')->firstOrFail();
        $examQuestion = $exam->questions()->firstOrFail();
        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'created_by' => $faculty->id,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => 'pending',
        ]);
        $this->assertSame($sharedItem->id, $examQuestion->question_bank_item_id);
        $this->assertSame($topic->id, $examQuestion->topic_id);
        $this->assertSame($sharedItem->question, $examQuestion->question);
        $this->assertSame($sharedItem->options, $examQuestion->options);
        $this->assertSame($sharedItem->correct_answer, $examQuestion->correct_answer);
        $this->assertSame('Shared questions', $examQuestion->topic);
        $this->assertSame($sharedItem->image_path, $examQuestion->image_path);
        $this->assertSame('hard', $examQuestion->difficulty);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
            'type' => FacultyExamApprovalRequestedNotification::class,
        ]);
        $this->assertSame(
            route('super-admin.tests.index'),
            $admin->notifications()->firstOrFail()->data['url'],
        );

        $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertSee('Examination approval requested')
            ->assertSee($faculty->name.' submitted '.$exam->title.' for approval.')
            ->assertSee('src="'.asset('storage/'.$sharedItem->image_path).'"', false)
            ->assertSee('notification-modal-trigger')
            ->assertSee('data-bs-target="#notificationModal"', false);

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('Faculty examination request')
            ->assertSee('Pending approval')
            ->assertDontSee('Approve');
    }

    public function test_admin_can_publish_an_exam_using_questions_from_multiple_faculty_banks(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $otherFaculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $networkTopic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'name' => 'Network security',
        ]);
        $protocolTopic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $otherFaculty->id,
            'name' => 'Web protocols',
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $networkTopic->id,
            'author_id' => $faculty->id,
            'question' => 'What protects web traffic?',
            'options' => ['HTTPS', 'FTP', 'SMTP', 'HTTP'],
            'correct_answer' => 'HTTPS',
            'topic' => 'Network security',
        ]);
        $otherItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $protocolTopic->id,
            'author_id' => $otherFaculty->id,
            'question' => 'Which protocol transfers web pages?',
            'options' => ['HTTPS', 'FTP', 'SMTP', 'IMAP'],
            'correct_answer' => 'HTTPS',
            'topic' => 'Network security',
        ]);
        $sameTopicItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $networkTopic->id,
            'author_id' => $faculty->id,
            'question' => 'Which layer secures a web connection?',
            'options' => ['Transport', 'Network', 'Application', 'Physical'],
            'correct_answer' => 'Transport',
            'topic' => 'Network security',
        ]);

        $this->actingAs($admin)
            ->post(route('super-admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Network Security Midterm',
                'description' => 'Answer every question.',
                'available_from' => '2026-03-20T11:00',
                'available_until' => '2026-03-20T13:00',
                'time_limit' => 60,
                'question_bank_item_ids' => [$item->id, $otherItem->id, $sameTopicItem->id],
            ])
            ->assertRedirect(route('super-admin.tests.index'))
            ->assertSessionHas('success');

        $exam = Exam::query()->where('title', 'Network Security Midterm')->firstOrFail();
        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $admin->id,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'topic' => 'Network security, Web protocols',
        ]);
        $this->assertSame('Scheduled', $exam->scheduleStatus());
        $this->assertSame(3, $exam->questions()->count());
        $questionIds = $exam->questions()->pluck('question_bank_item_id')->all();
        sort($questionIds);

        $this->assertSame(
            collect([$item->id, $otherItem->id, $sameTopicItem->id])->sort()->values()->all(),
            $questionIds,
        );
    }

    public function test_admin_cannot_publish_an_exam_using_another_programs_question(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $otherDepartment = Department::create(['name' => 'Education', 'code' => 'EDU']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $otherCourse = Course::create(['name' => 'Teaching', 'code' => 'TEACH', 'department_id' => $otherDepartment->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $otherFaculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $otherDepartment->id,
            'course_id' => $otherCourse->id,
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $otherCourse->id,
            'author_id' => $otherFaculty->id,
            'question' => 'Foreign question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($admin)
            ->post(route('super-admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Invalid examination',
                'topic' => 'Topic',
                'available_from' => now()->toDateTimeLocalString(),
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('tests', ['title' => 'Invalid examination']);
    }

    public function test_admin_cannot_create_an_exam_that_closes_before_it_opens(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($admin)
            ->post(route('super-admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Invalid window',
                'topic' => 'Topic',
                'available_from' => '2026-03-20T11:00',
                'available_until' => '2026-03-20T10:00',
                'time_limit' => 60,
                'question_count' => 1,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertSessionHasErrors('available_until');

        $this->assertDatabaseMissing('tests', ['title' => 'Invalid window']);
    }

    public function test_faculty_can_manually_select_questions_without_a_topic_or_auto_pick_count(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $topic = Topic::create([
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'name' => 'Algorithms',
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'topic_id' => $topic->id,
            'author_id' => $faculty->id,
            'question' => 'Question from this program?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($faculty)
            ->post(route('admin.tests.store-manual'), [
                'course_id' => $course->id,
                'title' => 'Manual selection without auto-pick',
                'available_from' => '2026-03-22T10:00',
                'time_limit' => 60,
                'auto_pick_count' => 2,
                'question_bank_item_ids' => [$item->id],
            ])
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Examination request submitted for Admin approval.');

        $exam = Exam::query()->where('title', 'Manual selection without auto-pick')->firstOrFail();
        $this->assertSame('Algorithms', $exam->topic);
        $this->assertSame(1, $exam->questions()->count());
    }

    public function test_faculty_can_schedule_an_exam_for_today_and_sees_a_two_day_scheduling_note(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question for a scheduled exam?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
            'topic' => 'Topic',
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.create', ['course_id' => $course->id]))
            ->assertSee('Suggestion: schedule at least two days ahead')
            ->assertDontSee('min="2026-03-22T10:00"', false);

        $this->post(route('admin.tests.store-manual'), [
            'course_id' => $course->id,
            'title' => 'Same day examination',
            'topic' => 'Topic',
            'available_from' => '2026-03-20T10:30',
            'time_limit' => 60,
            'question_count' => 1,
            'question_bank_item_ids' => [$item->id],
        ])
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Examination request submitted for Admin approval.');

        $this->assertDatabaseHas('tests', [
            'title' => 'Same day examination',
            'approval_status' => 'pending',
        ]);
    }

    public function test_faculty_can_create_requests_but_cannot_submit_to_the_admin_only_route(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $exam = Exam::create([
            'title' => 'Published examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
            'available_from' => now()->addHour(),
        ]);
        $analysisUrl = route('admin.item-analysis.index', ['test_id' => $exam->id]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('href="'.route('admin.tests.create').'"', false)
            ->assertSee('Create Examination')
            ->assertSee('Analyze')
            ->assertSee('href="'.e($analysisUrl).'"', false);

        $this->post(route('super-admin.tests.store-manual'), [])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_can_approve_a_faculty_exam_and_students_only_see_it_after_approval(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $student = User::factory()->create(['role' => 'student', 'department_id' => $department->id, 'course_id' => $course->id]);
        $bankItem = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Question awaiting Admin review?',
            'options' => ['Approve', 'Reject', 'Wait', 'Skip'],
            'correct_answer' => 'Approve',
        ]);
        $exam = Exam::create([
            'title' => 'Pending examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => 'pending',
            'available_from' => now()->subHour(),
        ]);
        Question::create([
            'test_id' => $exam->id,
            'question_bank_item_id' => $bankItem->id,
            'question' => $bankItem->question,
            'options' => $bankItem->options,
            'correct_answer' => $bankItem->correct_answer,
        ]);

        $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertSee('<h1 class="h2 fw-bold mb-2">Examinations</h1>', false)
            ->assertDontSee('Examinations &amp; Analysis')
            ->assertSee('exam-list__topic', false)
            ->assertSee('data-exam-detail-trigger="examDetailsModal'.$exam->id.'"', false)
            ->assertSee('tabindex="0"', false)
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('aria-label="Open details for '.$exam->title.'"', false)
            ->assertDontSee('exam-list__view-details', false)
            ->assertDontSee('bi-eye', false)
            ->assertSee('id="examDetailsModal'.$exam->id.'"', false)
            ->assertSee('Availability')
            ->assertSee('Questions')
            ->assertSee('Results')
            ->assertSee('Created by')
            ->assertSee('Time limit')
            ->assertSee('Review request')
            ->assertSee('id="reviewExamModal'.$exam->id.'"', false)
            ->assertSee('Question awaiting Admin review?')
            ->assertSee('Correct answer')
            ->assertSee('Question from '.$faculty->name."'s bank", false);

        $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertDontSee($exam->title);

        $this->actingAs($admin)
            ->post(route('super-admin.tests.approve', $exam))
            ->assertRedirect()
            ->assertSessionHas('success', 'Examination approved and published.');

        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'approval_status' => 'approved',
            'is_published' => true,
            'reviewed_by' => $admin->id,
        ]);
        $facultyNotification = $faculty->notifications()->firstOrFail();
        $this->assertSame(FacultyExamApprovalDecisionNotification::class, $facultyNotification->type);
        $this->assertSame('approved', $facultyNotification->data['decision']);
        $this->assertSame(route('admin.tests.index'), $facultyNotification->data['url']);

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('Examination Approved')
            ->assertSee('Your examination "Pending examination" was approved by Admin.')
            ->assertSee('role-sidebar-navbar', false)
            ->assertSee('id="roleSidebarToggle"', false)
            ->assertSee('aria-label="Collapse sidebar"', false)
            ->assertSee('data-sidebar-label="Modules"', false)
            ->assertSee('bi bi-journal-bookmark', false)
            ->assertSee('bi bi-people', false)
            ->assertSee('--role-sidebar-collapsed-width: 4.75rem', false)
            ->assertSee('position: fixed !important;', false)
            ->assertSee('padding-top: calc(3.75rem + 2rem) !important;', false)
            ->assertSee("localStorage.setItem('lemu.role-sidebar-collapsed'", false)
            ->assertSee('Examinations')
            ->assertSee('Analysis')
            ->assertSee(route('admin.item-analysis.index'), false)
            ->assertSee('sidebar-account-links', false)
            ->assertSee(route('admin.profile'), false)
            ->assertSee('data-bs-target="#themeSettingsModal"', false)
            ->assertSee('Logout')
            ->assertSee('Signed in as '.$faculty->name)
            ->assertSee('notification-modal-trigger')
            ->assertSee('notification-dropdown__list')
            ->assertSee('data-bs-target="#notificationModal"', false);

        $this->actingAs($faculty)
            ->get(route('admin.notifications.index', [
                'notification' => $facultyNotification->id,
                'return_to' => '/admin/tests',
            ]))
            ->assertSee('Your examination "Pending examination" was approved by Admin.')
            ->assertSee('notifications-page__sidebar', false)
            ->assertSee('notifications-page__reader', false)
            ->assertSee('Close notification')
            ->assertSee('Delete');
        $this->assertNull($facultyNotification->fresh()->read_at);

        $this->actingAs($faculty)
            ->post(route('admin.notifications.read', $facultyNotification->id))
            ->assertRedirect();
        $this->assertNotNull($facultyNotification->fresh()->read_at);

        $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertSee($exam->title);
    }

    public function test_admin_can_reject_a_faculty_exam_without_publishing_it(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $exam = Exam::create([
            'title' => 'Rejected examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('super-admin.tests.reject', $exam))
            ->assertRedirect()
            ->assertSessionHas('success', 'Examination request rejected.');

        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'approval_status' => 'rejected',
            'is_published' => false,
            'reviewed_by' => $admin->id,
        ]);
        $facultyNotification = $faculty->notifications()->firstOrFail();
        $this->assertSame('rejected', $facultyNotification->data['decision']);
        $this->assertSame('Examination Rejected', $facultyNotification->data['title']);

        $this->get(route('super-admin.tests.index'))
            ->assertViewHas('tests', fn ($tests): bool => $tests->isEmpty());

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertViewHas('tests', fn ($tests): bool => $tests->isEmpty());

        $otherFaculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $this->actingAs($otherFaculty)
            ->post(route('admin.notifications.read', $facultyNotification->id))
            ->assertNotFound();
        $this->assertNull($facultyNotification->fresh()->read_at);
    }

    public function test_admin_rejection_comment_is_saved_and_included_in_the_exam_creators_notification(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $exam = Exam::create([
            'title' => 'Examination needing revision',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
        ]);
        $comment = 'Please correct the answer key before resubmitting.';

        $this->actingAs($admin)
            ->post(route('super-admin.tests.reject', $exam), ['comment' => $comment])
            ->assertRedirect();

        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'rejection_comment' => $comment,
        ]);
        $this->assertSame(
            $comment,
            $faculty->notifications()->firstOrFail()->data['comment'],
        );

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertViewHas('tests', fn ($tests): bool => $tests->isEmpty());
    }

    public function test_examination_schedule_shows_ten_items_and_view_all_reveals_the_remaining_items(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);

        foreach (range(1, 13) as $examNumber) {
            Exam::create([
                'title' => "Scheduled examination {$examNumber}",
                'topic' => 'Topic',
                'department_id' => $department->id,
                'course_id' => $course->id,
                'created_by' => $admin->id,
                'is_general' => false,
                'is_scheduled_exam' => true,
                'is_published' => true,
                'available_from' => now()->addHours($examNumber),
            ]);
        }

        $defaultList = $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertSee('class="pagination"', false)
            ->assertDontSee('class="w-5 h-5"', false)
            ->assertSee('Showing 1–10 of 13 examinations.')
            ->assertSee('View all')
            ->assertViewHas('tests', fn ($tests): bool => $tests->count() === 10 && $tests->total() === 13);

        $this->get(route('super-admin.tests.index', ['view_all' => 1]))
            ->assertSee('Showing 1–13 of 13 examinations.')
            ->assertSee('Scheduled examination 1')
            ->assertSee('Scheduled examination 13')
            ->assertSee('Show first 10')
            ->assertViewHas('tests', fn ($tests): bool => $tests->count() === 13 && $tests->total() === 13);
    }

    public function test_exam_creator_can_edit_their_future_exam_and_faculty_changes_return_for_admin_review(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Updated question?',
            'options' => ['Right', 'Wrong one', 'Wrong two', 'Wrong three'],
            'correct_answer' => 'Right',
        ]);
        $exam = Exam::create([
            'title' => 'Original exam title',
            'topic' => 'Original topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'approval_status' => Exam::APPROVAL_STATUS_APPROVED,
            'reviewed_by' => $admin->id,
            'available_from' => now()->addHours(2),
            'available_until' => now()->addDay(),
            'time_limit' => 60,
        ]);
        Question::create([
            'test_id' => $exam->id,
            'question' => 'Original question?',
            'options' => ['A', 'B', 'C', 'D'],
            'correct_answer' => 'A',
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.edit', $exam))
            ->assertSee('Edit examination')
            ->assertSee('value="Original exam title"', false)
            ->assertSee('Updated question?');

        $this->put(route('admin.tests.update', $exam), [
            'title' => 'Updated exam title',
            'topic' => 'Updated topic',
            'description' => 'Updated instructions',
            'available_from' => '2026-03-20T13:00',
            'available_until' => '2026-03-20T15:00',
            'time_limit' => 45,
            'question_count' => 1,
            'question_bank_item_ids' => [$item->id],
        ])
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Examination updated and resubmitted for Admin approval.');

        $this->assertDatabaseHas('tests', [
            'id' => $exam->id,
            'title' => 'Updated exam title',
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'is_published' => false,
            'reviewed_by' => null,
        ]);
        $this->assertDatabaseHas('questions', [
            'test_id' => $exam->id,
            'question_bank_item_id' => $item->id,
            'question' => 'Updated question?',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
            'type' => FacultyExamApprovalRequestedNotification::class,
        ]);
    }

    public function test_only_the_creator_can_modify_future_exams_and_active_exams_cannot_be_modified(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $otherFaculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $futureExam = Exam::create([
            'title' => 'Another faculty future exam',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $otherFaculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'available_from' => now()->addHour(),
        ]);
        $activeExam = Exam::create([
            'title' => 'Active examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'available_from' => now()->subHour(),
        ]);
        $ownedFutureExam = Exam::create([
            'title' => 'My future examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'available_from' => now()->addHours(2),
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.edit', $futureExam))
            ->assertNotFound();
        $this->delete(route('admin.tests.destroy', $futureExam))
            ->assertNotFound();
        $this->get(route('admin.tests.edit', $activeExam))
            ->assertNotFound();

        $this->get(route('admin.tests.index'))
            ->assertSee('href="'.route('admin.tests.edit', $ownedFutureExam).'"', false)
            ->assertSee('id="examDetailsModal'.$ownedFutureExam->id.'"', false)
            ->assertSee('exam-list__delete-form', false)
            ->assertSee('action="'.route('admin.tests.destroy', $ownedFutureExam).'"', false)
            ->assertSee('data-delete-exam="'.$ownedFutureExam->id.'"', false)
            ->assertSee('action="'.route('admin.tests.destroy', $activeExam).'"', false)
            ->assertSee('data-delete-unavailable="'.$futureExam->id.'"', false)
            ->assertSee('Only the examination creator or an administrator can delete this examination.')
            ->assertDontSee('href="'.route('admin.tests.edit', $activeExam).'"', false)
            ->assertDontSee('href="'.route('admin.tests.edit', $futureExam).'"', false);

        $this->assertDatabaseHas('tests', ['id' => $futureExam->id]);
        $this->assertDatabaseHas('tests', ['id' => $activeExam->id]);

        $this->delete(route('admin.tests.destroy', $activeExam))
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Scheduled examination deleted.');

        $this->assertDatabaseMissing('tests', ['id' => $activeExam->id]);
    }

    public function test_faculty_can_delete_their_exam_and_existing_results(): void
    {
        $this->travelTo('2026-03-20 10:00:00');
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $exam = Exam::create([
            'title' => 'Future exam to delete',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'available_from' => now()->addHour(),
        ]);
        $student = User::factory()->create(['role' => 'student']);
        $result = Result::create([
            'user_id' => $student->id,
            'test_id' => $exam->id,
            'score' => 1,
            'total_questions' => 1,
            'passed' => true,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.index'))
            ->assertSee('This examination has 1 student result.', false)
            ->assertSee('class="staff-theme"', false)
            ->assertSee('--bs-primary: #701b2b;', false)
            ->assertSee('border-bottom: 2px solid #6b1020;', false)
            ->assertSee('border-right: 2px solid #cbd5e1;', false)
            ->assertSee('font-weight: 600;', false)
            ->assertSee('data-confirm-button="Delete examination"', false);

        $this->delete(route('admin.tests.destroy', $exam))
            ->assertRedirect(route('admin.tests.index'))
            ->assertSessionHas('success', 'Scheduled examination deleted.');

        $this->assertDatabaseMissing('tests', ['id' => $exam->id]);
        $this->assertDatabaseMissing('results', ['id' => $result->id]);
    }

    public function test_super_admin_can_delete_an_exam_created_by_faculty(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $exam = Exam::create([
            'title' => 'Faculty examination',
            'topic' => 'Topic',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'available_from' => now()->addHour(),
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super-admin']))
            ->delete(route('super-admin.tests.destroy', $exam))
            ->assertRedirect(route('super-admin.tests.index'))
            ->assertSessionHas('success', 'Scheduled examination deleted.');

        $this->assertDatabaseMissing('tests', ['id' => $exam->id]);
    }

    public function test_printable_exam_paper_shows_lemu_college_program_student_fields_and_options_only(): void
    {
        $department = Department::create(['name' => 'College of Engineering', 'code' => 'COE']);
        $course = Course::create(['name' => 'Civil Engineering', 'code' => 'CE', 'department_id' => $department->id]);
        $faculty = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $item = QuestionBankItem::create([
            'course_id' => $course->id,
            'author_id' => $faculty->id,
            'question' => 'Which structure carries the load?',
            'options' => ['Beam', 'Window', 'Door', 'Tile'],
            'correct_answer' => 'Beam',
            'explanation' => 'This explanation must remain private.',
            'image_path' => 'question-bank-images/beam-diagram.png',
            'difficulty' => 'moderate',
        ]);
        $exam = Exam::create([
            'title' => 'Structural Engineering Midterm',
            'topic' => 'Structural analysis',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $faculty->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => false,
            'approval_status' => Exam::APPROVAL_STATUS_PENDING,
            'available_from' => now()->addHour(),
        ]);
        Question::create([
            'test_id' => $exam->id,
            'question_bank_item_id' => $item->id,
            'question' => $item->question,
            'options' => $item->options,
            'correct_answer' => $item->correct_answer,
            'explanation' => $item->explanation,
            'image_path' => $item->image_path,
            'difficulty' => $item->difficulty,
        ]);

        $this->actingAs($faculty)
            ->get(route('admin.tests.print', $exam))
            ->assertSee('LEMU')
            ->assertSee('College of Engineering')
            ->assertSee('Civil Engineering')
            ->assertSee('Name:')
            ->assertSee('Date:')
            ->assertSee('Encircle the letter of the correct answer.')
            ->assertSee('Which structure carries the load?')
            ->assertSee('src="'.asset('storage/'.$item->image_path).'"', false)
            ->assertSee('Beam')
            ->assertSee('src="'.asset('storage/images/systemlogo.jpg').'"', false)
            ->assertDontSee('This explanation must remain private.')
            ->assertDontSee('Correct answer');

        $otherFaculty = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $this->actingAs($otherFaculty)
            ->get(route('admin.tests.print', $exam))
            ->assertNotFound();
    }

    public function test_admin_combined_examination_page_has_analysis_action_for_each_exam(): void
    {
        $department = Department::create(['name' => 'Computing', 'code' => 'COMP']);
        $course = Course::create(['name' => 'Software Engineering', 'code' => 'SE', 'department_id' => $department->id]);
        $admin = User::factory()->create(['role' => 'super-admin']);
        $exam = Exam::create([
            'title' => 'Network Security Midterm',
            'topic' => 'Network security',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'created_by' => $admin->id,
            'is_general' => false,
            'is_scheduled_exam' => true,
            'is_published' => true,
            'available_from' => now()->addHour(),
        ]);
        $analysisUrl = route('super-admin.item-analysis.index', ['course_id' => $course->id, 'test_id' => $exam->id]);

        $this->actingAs($admin)
            ->get(route('super-admin.tests.index'))
            ->assertSee('Examinations')
            ->assertSee('Analysis')
            ->assertSee('href="'.route('super-admin.item-analysis.index').'"', false)
            ->assertSee('Analyze')
            ->assertSee('href="'.e($analysisUrl).'"', false)
            ->assertSee('href="'.route('super-admin.tests.index').'"', false);
    }
}
