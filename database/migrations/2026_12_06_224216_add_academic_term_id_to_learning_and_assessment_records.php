<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['academic_term_id', 'course_id'], 'modules_term_course_index');
        });

        Schema::table('topics', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('subtopics', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['academic_term_id', 'module_id'], 'subtopics_term_module_index');
        });

        Schema::table('tests', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['academic_term_id', 'course_id'], 'tests_term_course_index');
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['academic_term_id', 'user_id', 'activity_date'], 'study_sessions_term_user_date_index');
        });

        Schema::table('results', function (Blueprint $table): void {
            $table->foreignId('academic_term_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['academic_term_id', 'user_id', 'test_id'], 'results_term_user_test_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('results', function (Blueprint $table): void {
            $table->dropIndex('results_term_user_test_index');
            $table->dropConstrainedForeignId('academic_term_id');
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropIndex('study_sessions_term_user_date_index');
            $table->dropConstrainedForeignId('academic_term_id');
        });

        Schema::table('tests', function (Blueprint $table): void {
            $table->dropIndex('tests_term_course_index');
            $table->dropConstrainedForeignId('academic_term_id');
        });

        Schema::table('subtopics', function (Blueprint $table): void {
            $table->dropIndex('subtopics_term_module_index');
            $table->dropConstrainedForeignId('academic_term_id');
        });

        Schema::table('topics', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('academic_term_id');
        });

        Schema::table('modules', function (Blueprint $table): void {
            $table->dropIndex('modules_term_course_index');
            $table->dropConstrainedForeignId('academic_term_id');
        });
    }
};
