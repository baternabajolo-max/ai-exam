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
        Schema::table('question_bank_items', function (Blueprint $table) {
            $table->foreignId('major_id')
                ->nullable()
                ->after('course_id')
                ->constrained('majors')
                ->restrictOnDelete();
            $table->index(
                ['course_id', 'major_id', 'topic_id'],
                'question_bank_items_course_major_topic_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('question_bank_items', function (Blueprint $table) {
            $table->dropIndex('question_bank_items_course_major_topic_index');
            $table->dropForeign(['major_id']);
            $table->dropColumn('major_id');
        });
    }
};
