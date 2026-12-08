<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Department extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'code', 'color_theme'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(User::class)->where('role', 'student');
    }

    public function tests()
    {
        return $this->hasMany(Test::class);
    }

    public function modules()
    {
        return $this->hasMany(Module::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    public function academicTerms(): HasMany
    {
        return $this->hasMany(AcademicTerm::class);
    }

    public function reviewers(): HasMany
    {
        return $this->hasMany(Reviewer::class);
    }

    public function leaderboardPositions(): HasMany
    {
        return $this->hasMany(DepartmentLeaderboardPosition::class);
    }

    public function studentEnrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function questionBankItems(): HasManyThrough
    {
        return $this->hasManyThrough(
            QuestionBankItem::class,
            Course::class,
            'department_id',
            'course_id',
        );
    }
}
