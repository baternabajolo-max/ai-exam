<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table): void {
            $table->foreignId('major_id')
                ->nullable()
                ->after('course_id')
                ->constrained('majors')
                ->restrictOnDelete();
            $table->unsignedBigInteger('major_scope_key')
                ->default(0)
                ->after('major_id');
            $table->dropUnique('topics_course_term_name_folder_unique');
            $table->dropUnique('topics_course_term_name_key_folder_unique');
        });

        DB::table('topics')
            ->where('is_folder', true)
            ->orderBy('id')
            ->chunkById(100, function ($topics): void {
                foreach ($topics as $topic) {
                    $majorIds = DB::table('question_bank_items')
                        ->join('majors', 'majors.id', '=', 'question_bank_items.major_id')
                        ->where('question_bank_items.topic_id', $topic->id)
                        ->where('majors.course_id', $topic->course_id)
                        ->distinct()
                        ->orderBy('question_bank_items.major_id')
                        ->pluck('question_bank_items.major_id');
                    $hasSharedItems = DB::table('question_bank_items')
                        ->where('topic_id', $topic->id)
                        ->whereNull('major_id')
                        ->exists();

                    if ($majorIds->isEmpty()) {
                        continue;
                    }

                    $primaryMajorId = (int) $majorIds->shift();
                    DB::table('topics')
                        ->where('id', $topic->id)
                        ->update([
                            'major_id' => $primaryMajorId,
                            'major_scope_key' => $primaryMajorId,
                        ]);

                    foreach ($majorIds as $majorId) {
                        $majorId = (int) $majorId;
                        $majorTopicId = DB::table('topics')->insertGetId([
                            'course_id' => $topic->course_id,
                            'major_id' => $majorId,
                            'major_scope_key' => $majorId,
                            'academic_term_id' => $topic->academic_term_id,
                            'created_by' => $topic->created_by,
                            'is_folder' => true,
                            'name' => $topic->name,
                            'name_key' => $topic->name_key,
                            'archived_at' => $topic->archived_at,
                            'archived_by' => $topic->archived_by,
                            'archive_source' => $topic->archive_source,
                            'created_at' => $topic->created_at,
                            'updated_at' => $topic->updated_at,
                        ]);

                        DB::table('question_bank_items')
                            ->where('topic_id', $topic->id)
                            ->where('major_id', $majorId)
                            ->update(['topic_id' => $majorTopicId]);
                    }

                    if ($hasSharedItems) {
                        $sharedTopicId = DB::table('topics')->insertGetId([
                            'course_id' => $topic->course_id,
                            'major_id' => null,
                            'major_scope_key' => 0,
                            'academic_term_id' => $topic->academic_term_id,
                            'created_by' => $topic->created_by,
                            'is_folder' => true,
                            'name' => $topic->name,
                            'name_key' => $topic->name_key,
                            'archived_at' => $topic->archived_at,
                            'archived_by' => $topic->archived_by,
                            'archive_source' => $topic->archive_source,
                            'created_at' => $topic->created_at,
                            'updated_at' => $topic->updated_at,
                        ]);

                        DB::table('question_bank_items')
                            ->where('topic_id', $topic->id)
                            ->whereNull('major_id')
                            ->update(['topic_id' => $sharedTopicId]);
                    }
                }
            });

        Schema::table('topics', function (Blueprint $table): void {
            $table->unique(
                ['course_id', 'academic_term_id', 'major_scope_key', 'name', 'is_folder'],
                'topics_course_term_major_name_folder_unique',
            );
            $table->unique(
                ['course_id', 'academic_term_id', 'major_scope_key', 'name_key', 'is_folder'],
                'topics_course_term_major_name_key_folder_unique',
            );
        });
    }

    public function down(): void
    {
        $hasDuplicateNames = DB::table('topics')
            ->select('course_id', 'academic_term_id', 'name', 'is_folder')
            ->groupBy('course_id', 'academic_term_id', 'name', 'is_folder')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        $hasDuplicateNameKeys = DB::table('topics')
            ->select('course_id', 'academic_term_id', 'name_key', 'is_folder')
            ->groupBy('course_id', 'academic_term_id', 'name_key', 'is_folder')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateNames || $hasDuplicateNameKeys) {
            throw new RuntimeException('Cannot remove major folder scope while duplicate topic names exist in a term.');
        }

        Schema::table('topics', function (Blueprint $table): void {
            $table->dropUnique('topics_course_term_major_name_folder_unique');
            $table->dropUnique('topics_course_term_major_name_key_folder_unique');
            $table->dropForeign(['major_id']);
            $table->dropColumn(['major_id', 'major_scope_key']);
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
};
