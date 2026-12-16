<?php

namespace App\Models;

use Database\Factories\QuestionBankItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBankItem extends Model
{
    /** @use HasFactory<QuestionBankItemFactory> */
    use HasFactory;

    protected $fillable = [
        'course_id',
        'major_id',
        'topic_id',
        'author_id',
        'subtopic_id',
        'question',
        'options',
        'correct_answer',
        'explanation',
        'topic',
        'image_path',
        'difficulty',
        'is_active',
        'needs_revision',
        'archived_at',
        'archived_by',
        'archive_source',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_active' => 'boolean',
            'needs_revision' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class);
    }

    public function topicRecord(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function subtopic(): BelongsTo
    {
        return $this->belongsTo(Subtopic::class);
    }

    public function testQuestions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}
