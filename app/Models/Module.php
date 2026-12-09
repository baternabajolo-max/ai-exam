<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    // MUST include 'logo_path' here or the image won't save
    protected $fillable = [
        'title',
        'description',
        'logo_path',
        'department_id',
        'course_id',
        'major_id',
        'academic_term_id',
        'copied_from_module_id',
        'archived_at',
        'archived_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'archived_at' => 'datetime',
        ];
    }

    public function scopeForStudent(Builder $query, User $student): void
    {
        $query->where('department_id', $student->department_id);

        $activeTerm = AcademicTerm::query()
            ->where('department_id', $student->department_id)
            ->where('status', AcademicTerm::STATUS_ACTIVE)
            ->first();

        if ($activeTerm !== null) {
            $enrollment = $student->studentEnrollments()
                ->where('academic_term_id', $activeTerm->id)
                ->where('status', StudentEnrollment::STATUS_ACTIVE)
                ->first();

            if ($enrollment === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where('course_id', $enrollment->course_id)
                ->where('academic_term_id', $activeTerm->id)
                ->whereNull('archived_at');
            $this->constrainToMajor($query, $enrollment->major_id);

            return;
        }

        if (AcademicTerm::query()->where('department_id', $student->department_id)->exists()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $courseIds = Course::query()
            ->where('department_id', $student->department_id)
            ->limit(2)
            ->pluck('id');

        if ($courseIds->count() >= 2) {
            if ($student->course_id === null) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->where('course_id', $student->course_id);
            $this->constrainToMajor($query, $student->major_id);

            return;
        }

        $query->where(function (Builder $courseQuery) use ($student): void {
            $courseQuery->whereNull('course_id');

            if ($student->course_id !== null) {
                $courseQuery->orWhere('course_id', $student->course_id);
            }
        });
        $this->constrainToMajor($query, $student->major_id);
    }

    public function scopeForFaculty(Builder $query, User $faculty): void
    {
        $query->where('department_id', $faculty->department_id)
            ->whereIn('course_id', $faculty->managedCourseIds());
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class);
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function subtopics(): HasMany
    {
        return $this->hasMany(Subtopic::class);
    }

    public function copies(): HasMany
    {
        return $this->hasMany(self::class, 'copied_from_module_id');
    }

    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_module_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    private function constrainToMajor(Builder $query, ?int $majorId): void
    {
        $query->where(function (Builder $majorQuery) use ($majorId): void {
            $majorQuery->whereNull('major_id');

            if ($majorId !== null) {
                $majorQuery->orWhere('major_id', $majorId);
            }
        });
    }
}
