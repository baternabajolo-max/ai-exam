<?php

namespace App\Services;

use App\Models\Result;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class StudentReadinessService
{
    /**
     * @return array{0: array<int, array{module_id: int, module: string, score: int|null, question_count: int}>, 1: int|null, 2: int, 3: int, 4: int}
     */
    public function forStudent(User $student, EloquentCollection $modules): array
    {
        $results = Result::query()
            ->where('user_id', $student->id)
            ->whereHas('test', fn ($query) => $query->where('is_general', true))
            ->with([
                'test.questions:id,test_id,question_bank_item_id',
                'test.questions.questionBankItem:id,subtopic_id',
                'test.questions.questionBankItem.subtopic:id,module_id',
            ])
            ->latest()
            ->take(1)
            ->get(['id', 'test_id', 'score', 'total_questions', 'answers', 'answers_summary']);
        $moduleStats = [];

        foreach ($modules as $module) {
            $moduleStats[$module->id] = [
                'module' => $module->title,
                'question_count' => 0,
                'correct_count' => 0,
            ];
        }

        $latestAnswerCount = 0;
        foreach ($results as $result) {
            $test = $result->test;
            if (! $test) {
                continue;
            }

            $answers = $result->answers;
            if (! is_array($answers) || $answers === []) {
                $answers = $result->answers_summary;
            }

            while (is_string($answers)) {
                $answers = json_decode($answers, true);
            }

            if (! is_array($answers)) {
                continue;
            }

            $latestAnswerCount = count($answers);
            $questionModuleIds = [];
            foreach ($test->questions as $question) {
                $moduleId = $question->questionBankItem?->subtopic?->module_id;
                if ($moduleId === null || ! array_key_exists($moduleId, $moduleStats)) {
                    continue;
                }

                $questionModuleIds['question:'.$question->id] = $moduleId;
                if ($question->question_bank_item_id !== null) {
                    $questionModuleIds['bank:'.$question->question_bank_item_id] = $moduleId;
                }
            }

            foreach ($answers as $answerKey => $answer) {
                if (! is_array($answer)) {
                    continue;
                }

                $questionId = $answer['question_id'] ?? $answerKey;
                $questionBankItemId = $answer['question_bank_item_id'] ?? null;
                $moduleId = $questionBankItemId === null
                    ? null
                    : ($questionModuleIds['bank:'.$questionBankItemId] ?? null);
                $moduleId ??= $questionModuleIds['question:'.$questionId] ?? null;
                if ($moduleId === null) {
                    continue;
                }

                $moduleStats[$moduleId]['question_count']++;

                $isCorrect = $answer['is_correct'] ?? null;
                if (! is_bool($isCorrect)) {
                    $studentAnswer = $answer['user_answer'] ?? $answer['student_answer'] ?? null;
                    $correctAnswer = $answer['correct_answer'] ?? null;
                    $isCorrect = $studentAnswer !== null
                        && $correctAnswer !== null
                        && strcasecmp((string) $studentAnswer, (string) $correctAnswer) === 0;
                }

                if ($isCorrect) {
                    $moduleStats[$moduleId]['correct_count']++;
                }
            }
        }

        $readinessModules = [];
        foreach ($moduleStats as $moduleId => $stats) {
            $isAssessed = $stats['question_count'] > 0;

            $readinessModules[] = [
                'module_id' => (int) $moduleId,
                'module' => $stats['module'],
                'score' => $isAssessed
                    ? (int) round(($stats['correct_count'] / $stats['question_count']) * 100)
                    : null,
                'question_count' => $stats['question_count'],
            ];
        }

        $latestResult = $results->first();
        $assessedQuestionCount = $latestResult === null
            ? 0
            : (int) ($latestResult->total_questions ?: ($latestAnswerCount ?: array_sum(array_column($moduleStats, 'question_count'))));
        $readinessScore = $latestResult === null || $assessedQuestionCount === 0
            ? null
            : (int) round(($latestResult->score / $assessedQuestionCount) * 100);

        $assessedModuleCount = count(array_filter(
            $readinessModules,
            static fn (array $module): bool => $module['score'] !== null,
        ));

        return [$readinessModules, $readinessScore, $results->count(), $assessedModuleCount, $assessedQuestionCount];
    }
}
