<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table): void {
            $table->dropUnique(['course_id', 'name', 'is_folder']);
            $table->dropUnique(['course_id', 'name_key', 'is_folder']);
            $table->unique(
                ['course_id', 'academic_term_id', 'name', 'is_folder'],
                'topics_course_term_name_folder_unique',
            );
            $table->unique(
                ['course_id', 'academic_term_id', 'name_key', 'is_folder'],
                'topics_course_term_name_key_folder_unique',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDuplicateNames = DB::table('topics')
            ->select('course_id', 'name', 'is_folder')
            ->groupBy('course_id', 'name', 'is_folder')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        $hasDuplicateNameKeys = DB::table('topics')
            ->select('course_id', 'name_key', 'is_folder')
            ->groupBy('course_id', 'name_key', 'is_folder')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateNames || $hasDuplicateNameKeys) {
            throw new RuntimeException('Cannot restore course-wide topic uniqueness while duplicate topic names exist across terms.');
        }

        Schema::table('topics', function (Blueprint $table): void {
            $table->dropUnique('topics_course_term_name_folder_unique');
            $table->dropUnique('topics_course_term_name_key_folder_unique');
            $table->unique(['course_id', 'name', 'is_folder']);
            $table->unique(['course_id', 'name_key', 'is_folder']);
        });
    }
};
