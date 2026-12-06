<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AcademicTermMigrationTest extends TestCase
{
    public function test_merging_semester_terms_preserves_annual_history_and_latest_enrollment_status(): void
    {
        $originalConnection = DB::getDefaultConnection();
        config([
            'database.connections.term_migration_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('term_migration_test');
        DB::setDefaultConnection('term_migration_test');

        try {
            $this->createLegacySchema();
            [$archivedTermId, $activeTermId] = $this->createSemesterTermRecords();

            $migration = require base_path('database/migrations/2026_12_07_004739_merge_academic_terms_by_year_and_remove_semester.php');
            $migration->up();

            $term = DB::table('academic_terms')->sole();
            $this->assertSame($activeTermId, (int) $term->id);
            $this->assertSame('2026-2027', $term->academic_year);
            $this->assertSame('active', $term->status);
            $this->assertSame('2026-08-01', $term->starts_on);
            $this->assertSame('2027-05-30', $term->ends_on);
            $this->assertFalse(Schema::hasColumn('academic_terms', 'semester'));

            $this->assertDatabaseCount('academic_terms', 1);
            $this->assertDatabaseCount('academic_term_courses', 2);
            $this->assertDatabaseHas('modules', [
                'id' => 1,
                'academic_term_id' => $activeTermId,
            ]);
            $this->assertDatabaseHas('tests', [
                'id' => 1,
                'academic_term_id' => $activeTermId,
            ]);
            $this->assertDatabaseHas('subtopics', [
                'id' => 1,
                'academic_term_id' => $activeTermId,
            ]);
            $this->assertDatabaseCount('student_enrollments', 1);
            $this->assertDatabaseHas('student_enrollments', [
                'id' => 2,
                'academic_term_id' => $activeTermId,
                'status' => 'completed',
                'enrolled_at' => '2026-08-01 00:00:00',
            ]);
            $this->assertDatabaseHas('results', [
                'id' => 1,
                'academic_term_id' => $activeTermId,
                'student_enrollment_id' => 2,
            ]);
            $this->assertDatabaseHas('study_sessions', [
                'id' => 1,
                'academic_term_id' => $activeTermId,
                'student_enrollment_id' => 2,
            ]);
            $this->assertDatabaseCount('topics', 1);
            $this->assertDatabaseHas('question_bank_items', [
                'id' => 1,
                'topic_id' => 1,
            ]);
            $this->assertDatabaseHas('question_bank_items', [
                'id' => 2,
                'topic_id' => 1,
            ]);
            $this->assertDatabaseHas('questions', [
                'id' => 1,
                'topic_id' => 1,
            ]);
            $this->assertDatabaseHas('questions', [
                'id' => 2,
                'topic_id' => 1,
            ]);
            $this->assertDatabaseMissing('academic_terms', ['id' => $archivedTermId]);
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('term_migration_test');
            config(['database.connections.term_migration_test' => null]);
        }
    }

    private function createLegacySchema(): void
    {
        Schema::create('academic_terms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->string('academic_year', 20);
            $table->string('semester', 20);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('activated_at')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->timestamps();
            $table->unique(
                ['department_id', 'academic_year', 'semester'],
                'academic_terms_department_year_semester_unique',
            );
        });

        Schema::create('academic_term_courses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('academic_term_id');
            $table->unsignedBigInteger('course_id');
            $table->timestamps();
            $table->unique(['academic_term_id', 'course_id']);
        });

        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('academic_term_id');
            $table->string('status', 20);
            $table->dateTime('enrolled_at');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'academic_term_id'], 'student_enrollments_user_term_unique');
        });

        foreach (['modules', 'subtopics', 'tests'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('academic_term_id')->nullable();
            });
        }

        foreach (['results', 'study_sessions'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('academic_term_id')->nullable();
                $table->unsignedBigInteger('student_enrollment_id')->nullable();
            });
        }

        Schema::create('topics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('academic_term_id')->nullable();
            $table->string('name');
            $table->string('name_key');
            $table->boolean('is_folder');
            $table->unique(
                ['course_id', 'academic_term_id', 'name', 'is_folder'],
                'topics_course_term_name_folder_unique',
            );
            $table->unique(
                ['course_id', 'academic_term_id', 'name_key', 'is_folder'],
                'topics_course_term_name_key_folder_unique',
            );
        });

        foreach (['question_bank_items', 'questions'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('topic_id')->nullable();
            });
        }
    }

    /**
     * @return array{int, int}
     */
    private function createSemesterTermRecords(): array
    {
        $firstTermId = DB::table('academic_terms')->insertGetId([
            'department_id' => 1,
            'academic_year' => '2026 - 2027',
            'semester' => '1st Semester',
            'starts_on' => '2026-08-01',
            'ends_on' => '2026-12-20',
            'status' => 'archived',
            'activated_at' => '2026-08-01 00:00:00',
            'archived_at' => '2026-12-20 00:00:00',
            'created_at' => '2026-08-01 00:00:00',
            'updated_at' => '2026-12-20 00:00:00',
        ]);
        $secondTermId = DB::table('academic_terms')->insertGetId([
            'department_id' => 1,
            'academic_year' => '2026-2027',
            'semester' => '2nd Semester',
            'starts_on' => '2027-01-10',
            'ends_on' => '2027-05-30',
            'status' => 'active',
            'activated_at' => '2027-01-10 00:00:00',
            'activated_by' => 7,
            'created_at' => '2027-01-10 00:00:00',
            'updated_at' => '2027-01-10 00:00:00',
        ]);

        DB::table('academic_term_courses')->insert([
            ['academic_term_id' => $firstTermId, 'course_id' => 11],
            ['academic_term_id' => $secondTermId, 'course_id' => 12],
        ]);

        DB::table('student_enrollments')->insert([
            [
                'id' => 1,
                'user_id' => 21,
                'department_id' => 1,
                'course_id' => 11,
                'academic_term_id' => $firstTermId,
                'status' => 'active',
                'enrolled_at' => '2026-08-01 00:00:00',
                'ended_at' => null,
                'created_at' => '2026-08-01 00:00:00',
                'updated_at' => '2026-08-01 00:00:00',
            ],
            [
                'id' => 2,
                'user_id' => 21,
                'department_id' => 1,
                'course_id' => 12,
                'academic_term_id' => $secondTermId,
                'status' => 'completed',
                'enrolled_at' => '2027-01-10 00:00:00',
                'ended_at' => '2027-05-30 00:00:00',
                'created_at' => '2027-01-10 00:00:00',
                'updated_at' => '2027-05-30 00:00:00',
            ],
        ]);

        DB::table('modules')->insert(['id' => 1, 'academic_term_id' => $firstTermId]);
        DB::table('subtopics')->insert(['id' => 1, 'academic_term_id' => $firstTermId]);
        DB::table('tests')->insert(['id' => 1, 'academic_term_id' => $secondTermId]);
        DB::table('results')->insert([
            ['id' => 1, 'academic_term_id' => $firstTermId, 'student_enrollment_id' => 1],
            ['id' => 2, 'academic_term_id' => $secondTermId, 'student_enrollment_id' => 2],
        ]);
        DB::table('study_sessions')->insert([
            ['id' => 1, 'academic_term_id' => $firstTermId, 'student_enrollment_id' => 1],
            ['id' => 2, 'academic_term_id' => $secondTermId, 'student_enrollment_id' => 2],
        ]);

        $firstTopicId = DB::table('topics')->insertGetId([
            'course_id' => 11,
            'academic_term_id' => $firstTermId,
            'name' => 'Biology',
            'name_key' => 'biology',
            'is_folder' => true,
        ]);
        $secondTopicId = DB::table('topics')->insertGetId([
            'course_id' => 11,
            'academic_term_id' => $secondTermId,
            'name' => 'Biology',
            'name_key' => 'biology',
            'is_folder' => true,
        ]);
        DB::table('question_bank_items')->insert([
            ['id' => 1, 'topic_id' => $firstTopicId],
            ['id' => 2, 'topic_id' => $secondTopicId],
        ]);
        DB::table('questions')->insert([
            ['id' => 1, 'topic_id' => $firstTopicId],
            ['id' => 2, 'topic_id' => $secondTopicId],
        ]);

        return [$firstTermId, $secondTermId];
    }
}
