<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class AcademicTerm extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'department_id',
        'academic_year',
        'starts_on',
        'ends_on',
        'status',
        'activated_at',
        'activated_by',
        'archived_at',
        'archived_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'activated_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'academic_term_courses')
            ->withPivot(['ended_at', 'ended_by', 'majors_restricted'])
            ->withTimestamps();
    }

    public function activeCourses(): BelongsToMany
    {
        return $this->courses()->wherePivotNull('ended_at');
    }

    public function restrictsMajorsForCourse(int $courseId): bool
    {
        return (bool) DB::table('academic_term_courses')
            ->where('academic_term_id', $this->id)
            ->where('course_id', $courseId)
            ->value('majors_restricted');
    }

    public function offersMajorForCourse(int $courseId, ?int $majorId): bool
    {
        if ($majorId === null) {
            return ! $this->restrictsMajorsForCourse($courseId);
        }

        $majorOffering = DB::table('academic_term_course_majors')
            ->where('academic_term_id', $this->id)
            ->where('course_id', $courseId)
            ->where('major_id', $majorId)
            ->first(['ended_at']);

        if ($majorOffering !== null) {
            return $majorOffering->ended_at === null;
        }

        return ! $this->restrictsMajorsForCourse($courseId);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class);
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }

    public function subtopics(): HasMany
    {
        return $this->hasMany(Subtopic::class);
    }

    public function tests(): HasMany
    {
        return $this->hasMany(Test::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }
}
