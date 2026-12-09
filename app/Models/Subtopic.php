<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subtopic extends Model
{
    public const TEXT_EXTRACTION_NOT_REQUIRED = 'not_required';

    public const TEXT_EXTRACTION_PENDING = 'pending';

    public const TEXT_EXTRACTION_PROCESSING = 'processing';

    public const TEXT_EXTRACTION_COMPLETED = 'completed';

    public const TEXT_EXTRACTION_FAILED = 'failed';

    protected $fillable = [
        'module_id',
        'academic_term_id',
        'copied_from_subtopic_id',
        'title',
        'description',
        'file_path',
        'extracted_text',
        'text_extraction_status',
        'needs_revision',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'needs_revision' => 'boolean',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_subtopic_id');
    }

    public function tests(): HasMany
    {
        return $this->hasMany(Test::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function questionBankItems(): HasMany
    {
        return $this->hasMany(QuestionBankItem::class);
    }

    /**
     * Calculate the max points earned based on a 30-point scale.
     */
    public function getEarnedPointsAttribute()
    {
        $userId = auth()->id();

        return $userId ? $this->earnedPointsForUser((int) $userId) : 0;
    }

    public function earnedPointsForUser(int $userId): int
    {
        if (! $userId) {
            return 0;
        }

        $latestResult = Result::query()
            ->where('user_id', $userId)
            ->where(function ($ownershipQuery) use ($userId): void {
                $ownershipQuery
                    ->where(function ($legacyQuery): void {
                        $legacyQuery->whereNull('academic_term_id')
                            ->whereNull('student_enrollment_id');
                    })
                    ->orWhereHas('studentEnrollment', fn ($enrollmentQuery) => $enrollmentQuery
                        ->where('user_id', $userId)
                        ->whereColumn('student_enrollments.academic_term_id', 'results.academic_term_id'));
            })
            ->whereHas('test', function ($query): void {
                $query->where('subtopic_id', $this->id);
                if ($this->academic_term_id !== null) {
                    $query->where('academic_term_id', $this->academic_term_id);
                }
            })
            ->latest('created_at')
            ->latest('id')
            ->first();

        if (! $latestResult) {
            return 0;
        }

        $snapshot = $latestResult->answers;
        $questionsData = is_string($snapshot) ? json_decode($snapshot, true) : json_decode(json_encode($snapshot), true);
        $totalQuestions = is_array($questionsData) ? count($questionsData) : 0;
        $totalQuestions = $totalQuestions ?: (int) $latestResult->total_questions;

        if ($totalQuestions === 0) {
            $totalQuestions = Question::where('test_id', $latestResult->test_id)->count();
        }

        if ($totalQuestions === 0) {
            return 0;
        }

        $percentage = $latestResult->score / $totalQuestions;

        return round($percentage * 30);
    }
}
