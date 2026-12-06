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
        Schema::table('results', function (Blueprint $table): void {
            $table->foreignId('student_enrollment_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['student_enrollment_id', 'academic_term_id'], 'results_enrollment_term_index');
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->foreignId('student_enrollment_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(
                ['student_enrollment_id', 'academic_term_id'],
                'study_sessions_enrollment_term_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropIndex('study_sessions_enrollment_term_index');
            $table->dropConstrainedForeignId('student_enrollment_id');
        });

        Schema::table('results', function (Blueprint $table): void {
            $table->dropIndex('results_enrollment_term_index');
            $table->dropConstrainedForeignId('student_enrollment_id');
        });
    }
};
