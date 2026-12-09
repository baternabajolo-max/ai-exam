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
        if (! Schema::hasColumn('academic_term_courses', 'majors_restricted')) {
            Schema::table('academic_term_courses', function (Blueprint $table) {
                $table->boolean('majors_restricted')->default(false);
            });
        }

        if (! Schema::hasTable('academic_term_course_majors')) {
            Schema::create('academic_term_course_majors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('academic_term_id')->constrained()->cascadeOnDelete();
                $table->foreignId('course_id')->constrained()->restrictOnDelete();
                $table->foreignId('major_id')->constrained()->restrictOnDelete();
                $table->timestamps();

                $table->unique(['academic_term_id', 'course_id', 'major_id'], 'term_course_major_unique');
            });
        } elseif (! Schema::hasIndex('academic_term_course_majors', ['academic_term_id', 'course_id', 'major_id'])) {
            Schema::table('academic_term_course_majors', function (Blueprint $table) {
                $table->unique(['academic_term_id', 'course_id', 'major_id'], 'term_course_major_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('academic_term_course_majors');

        if (Schema::hasColumn('academic_term_courses', 'majors_restricted')) {
            Schema::table('academic_term_courses', function (Blueprint $table) {
                $table->dropColumn('majors_restricted');
            });
        }
    }
};
