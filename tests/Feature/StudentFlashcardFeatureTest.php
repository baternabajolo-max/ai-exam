<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Achievement;
use App\Models\Course;
use App\Models\Department;
use App\Models\Module;
use App\Models\Question;
use App\Models\QuestionBankItem;
use App\Models\Result;
use App\Models\StudySession;
use App\Models\Subtopic;
use App\Models\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentFlashcardFeatureTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_student_can_save_a_flashcard_with_a_supported_color(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $module = Module::create(['department_id' => $department->id, 'title' => 'Networking']);
        $subtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'TCP']);
        $student = User::factory()->create(['role' => 'student', 'department_id' => $department->id]);

        $this->actingAs($student)
            ->post(route('student.flashcards.store'), [
                'front' => 'TCP',
                'back' => 'Transmission Control Protocol',
                'color' => 'pink',
                'subtopic_id' => $subtopic->id,
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('flashcards', [
            'user_id' => $student->id,
            'front' => 'TCP',
            'color' => 'pink',
        ]);
    }

    public function test_student_can_edit_an_owned_flashcard(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $student = User::factory()->create(['role' => 'student', 'department_id' => $department->id]);
        $flashcard = $student->flashcards()->create([
            'front' => 'TCP',
            'back' => null,
            'color' => 'blue',
        ]);

        $this->actingAs($student)
            ->put(route('student.flashcards.update', $flashcard), [
                'front' => 'TCP',
                'back' => 'Transmission Control Protocol',
                'description' => 'Updated definition',
                'color' => 'green',
            ])
            ->assertSessionHas('success', 'Flashcard updated.');

        $this->assertDatabaseHas('flashcards', [
            'id' => $flashcard->id,
            'back' => 'Transmission Control Protocol',
            'description' => 'Updated definition',
            'color' => 'green',
        ]);
    }

    public function test_flashcard_deletion_uses_the_shared_sweetalert_confirmation(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $student = User::factory()->create(['role' => 'student', 'department_id' => $department->id]);
        $student->flashcards()->create([
            'front' => 'TCP',
            'back' => 'Transmission Control Protocol',
            'color' => 'blue',
        ]);

        $this->actingAs($student)
            ->get(route('student.flashcards.index'))
            ->assertSee('data-confirm-title="Delete this flashcard?"', false)
            ->assertSee('data-confirm-button="Delete flashcard"', false)
            ->assertSee('js/confirm-actions.js')
            ->assertDontSee('onsubmit="return confirm(', false);
    }

    public function test_deleting_a_subtopic_with_quiz_results_preserves_historical_records(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'total_points' => 24,
        ]);
        $module = Module::create(['department_id' => $department->id, 'course_id' => $course->id, 'title' => 'Networking']);
        $subtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'TCP']);
        $test = Test::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'title' => 'TCP - Review Quiz',
            'topic' => 'TCP',
            'subtopic_id' => $subtopic->id,
        ]);

        foreach (range(1, 10) as $number) {
            Question::create([
                'test_id' => $test->id,
                'question' => 'Question '.$number,
                'options' => ['A', 'B', 'C', 'D'],
                'correct_answer' => 'A',
            ]);
        }

        Result::create([
            'user_id' => $student->id,
            'test_id' => $test->id,
            'score' => 8,
            'total_questions' => 10,
            'answers' => array_fill(0, 10, ['is_correct' => true]),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.subtopics.destroy', $subtopic))
            ->assertSessionHasErrors('subtopic');

        $this->assertDatabaseHas('users', ['id' => $student->id, 'total_points' => 24]);
        $this->assertModelExists($subtopic);
        $this->assertModelExists($test);
        $this->assertDatabaseHas('results', ['test_id' => $test->id, 'user_id' => $student->id]);
    }

    public function test_deleting_a_subtopic_with_quiz_history_does_not_change_other_points_or_achievements(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
            'total_points' => 18,
        ]);
        $achievement = Achievement::create([
            'title' => 'Ten Points',
            'description' => 'Earn ten points.',
            'required_points' => 10,
            'is_active' => true,
        ]);
        $student->achievements()->attach($achievement);
        $module = Module::create(['department_id' => $department->id, 'course_id' => $course->id, 'title' => 'Networking']);
        $removedSubtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'TCP']);
        $remainingSubtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'UDP']);
        $removedTest = Test::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'title' => 'TCP - Review Quiz',
            'topic' => 'TCP',
            'subtopic_id' => $removedSubtopic->id,
        ]);
        $remainingTest = Test::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'title' => 'UDP - Review Quiz',
            'topic' => 'UDP',
            'subtopic_id' => $remainingSubtopic->id,
        ]);

        foreach ([$removedTest, $remainingTest] as $test) {
            foreach (range(1, 10) as $number) {
                Question::create([
                    'test_id' => $test->id,
                    'question' => 'Question '.$number,
                    'options' => ['A', 'B', 'C', 'D'],
                    'correct_answer' => 'A',
                ]);
            }
        }

        Result::create(['user_id' => $student->id, 'test_id' => $removedTest->id, 'score' => 4, 'total_questions' => 10, 'answers' => array_fill(0, 10, ['is_correct' => true])]);
        Result::create(['user_id' => $student->id, 'test_id' => $remainingTest->id, 'score' => 2, 'total_questions' => 10, 'answers' => array_fill(0, 10, ['is_correct' => true])]);

        $this->actingAs($admin)
            ->delete(route('admin.subtopics.destroy', $removedSubtopic))
            ->assertSessionHasErrors('subtopic');

        $this->assertDatabaseHas('users', ['id' => $student->id, 'total_points' => 18]);
        $this->assertDatabaseHas('user_achievements', ['user_id' => $student->id, 'achievement_id' => $achievement->id]);
        $this->assertModelExists($removedTest);
        $this->assertModelExists($remainingTest);
    }

    public function test_deleting_a_subtopic_with_study_or_question_bank_history_is_blocked(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $module = Module::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'title' => 'Networking',
        ]);
        $studiedSubtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'TCP']);
        $bankSubtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'UDP']);
        StudySession::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'subtopic_id' => $studiedSubtopic->id,
            'activity_date' => today(),
            'active_seconds' => 60,
            'started_at' => now()->subMinute(),
            'last_heartbeat_at' => now(),
        ]);
        QuestionBankItem::create([
            'course_id' => $course->id,
            'subtopic_id' => $bankSubtopic->id,
            'question' => 'Which protocol is connectionless?',
            'options' => ['TCP', 'UDP'],
            'correct_answer' => 'UDP',
        ]);

        foreach ([$studiedSubtopic, $bankSubtopic] as $subtopic) {
            $this->actingAs($admin)
                ->delete(route('admin.subtopics.destroy', $subtopic))
                ->assertSessionHasErrors('subtopic');

            $this->assertModelExists($subtopic);
        }
    }

    public function test_student_points_ignore_unlinked_quizzes_with_matching_topic_titles(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $student = User::factory()->create(['role' => 'student', 'department_id' => $department->id, 'total_points' => 18]);
        $module = Module::create(['department_id' => $department->id, 'title' => 'Networking']);
        $subtopic = Subtopic::create(['module_id' => $module->id, 'title' => 'Remaining topic']);
        $remainingTest = Test::create([
            'department_id' => $department->id,
            'title' => 'Remaining topic - Review Quiz',
            'topic' => 'Remaining topic',
            'subtopic_id' => $subtopic->id,
        ]);
        $orphanTest = Test::create([
            'department_id' => $department->id,
            'title' => 'Remaining topic - Review Quiz from another term',
            'topic' => 'Remaining topic',
        ]);

        foreach ([$remainingTest, $orphanTest] as $test) {
            Question::create([
                'test_id' => $test->id,
                'question' => 'Question',
                'options' => ['A', 'B'],
                'correct_answer' => 'A',
            ]);
        }

        Result::create(['user_id' => $student->id, 'test_id' => $remainingTest->id, 'score' => 1, 'total_questions' => 1, 'answers' => [['is_correct' => true]]]);
        Result::create(['user_id' => $student->id, 'test_id' => $orphanTest->id, 'score' => 0, 'total_questions' => 1, 'answers' => [['is_correct' => false]]]);

        $this->actingAs($student)
            ->get(route('student.achievements'))
            ->assertViewHas('user', fn (User $user): bool => $user->total_points === 30);
    }

    public function test_subtopic_points_use_its_stable_id_when_terms_share_a_title(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $course = Course::create(['name' => 'Computer Science', 'code' => 'CS', 'department_id' => $department->id]);
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'course_id' => $course->id,
        ]);
        $firstTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2025-2026',
            'status' => AcademicTerm::STATUS_ARCHIVED,
        ]);
        $secondTerm = AcademicTerm::create([
            'department_id' => $department->id,
            'academic_year' => '2026-2027',
            'status' => AcademicTerm::STATUS_ACTIVE,
        ]);
        $firstModule = Module::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $firstTerm->id,
            'title' => 'Networking',
        ]);
        $secondModule = Module::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $secondTerm->id,
            'title' => 'Networking',
        ]);
        $firstSubtopic = Subtopic::create([
            'module_id' => $firstModule->id,
            'academic_term_id' => $firstTerm->id,
            'title' => 'TCP',
        ]);
        $secondSubtopic = Subtopic::create([
            'module_id' => $secondModule->id,
            'academic_term_id' => $secondTerm->id,
            'title' => 'TCP',
        ]);
        $firstTest = Test::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $firstTerm->id,
            'subtopic_id' => $firstSubtopic->id,
            'title' => 'TCP - Review Quiz',
            'topic' => 'TCP',
        ]);
        $secondTest = Test::create([
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_term_id' => $secondTerm->id,
            'subtopic_id' => $secondSubtopic->id,
            'title' => 'TCP - Review Quiz',
            'topic' => 'TCP',
        ]);
        Result::create([
            'user_id' => $student->id,
            'test_id' => $firstTest->id,
            'score' => 9,
            'total_questions' => 10,
        ]);
        Result::create([
            'user_id' => $student->id,
            'test_id' => $secondTest->id,
            'score' => 1,
            'total_questions' => 10,
        ]);

        $this->assertSame(27, $firstSubtopic->earnedPointsForUser($student->id));
    }
}
