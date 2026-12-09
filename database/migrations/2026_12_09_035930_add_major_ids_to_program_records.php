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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->after('course_id')->constrained('majors')->restrictOnDelete();
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->after('course_id')->constrained('majors')->restrictOnDelete();
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->after('course_id')->constrained('majors')->restrictOnDelete();
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->after('course_id')->constrained('majors')->restrictOnDelete();
        });

        Schema::table('reviewers', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->after('department_id')->constrained('majors')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviewers', function (Blueprint $table) {
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });

        Schema::table('tests', function (Blueprint $table) {
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });

        Schema::table('student_enrollments', function (Blueprint $table) {
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });
    }
};
