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
        Schema::table('topics', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archive_source', 20)->nullable();
            $table->index(['academic_term_id', 'archived_at'], 'topics_term_archive_index');
        });

        DB::table('topics')
            ->where('is_folder', true)
            ->whereNotNull('academic_term_id')
            ->whereIn('id', DB::table('question_bank_items')
                ->whereNotNull('topic_id')
                ->whereNotNull('archived_at')
                ->select('topic_id'))
            ->orderBy('id')
            ->chunkById(100, function ($topics): void {
                foreach ($topics as $topic) {
                    $legacyArchive = DB::table('question_bank_items')
                        ->where('topic_id', $topic->id)
                        ->whereNotNull('archived_at')
                        ->orderBy('archived_at')
                        ->orderBy('id')
                        ->first(['archived_at', 'archived_by']);

                    if ($legacyArchive === null) {
                        continue;
                    }

                    DB::table('topics')
                        ->where('id', $topic->id)
                        ->whereNull('archived_at')
                        ->update([
                            'archived_at' => $legacyArchive->archived_at,
                            'archived_by' => $legacyArchive->archived_by,
                            'archive_source' => 'manual',
                            'updated_at' => now(),
                        ]);

                    DB::table('question_bank_items')
                        ->where('topic_id', $topic->id)
                        ->whereNotNull('archived_at')
                        ->update([
                            'archived_at' => null,
                            'archived_by' => null,
                        ]);
                }
            });

        DB::table('topics')
            ->join('academic_terms', 'academic_terms.id', '=', 'topics.academic_term_id')
            ->where('topics.is_folder', true)
            ->whereNull('topics.archived_at')
            ->where('academic_terms.status', 'archived')
            ->select([
                'topics.id',
                'academic_terms.archived_at as term_archived_at',
                'academic_terms.archived_by as term_archived_by',
            ])
            ->orderBy('topics.id')
            ->chunkById(100, function ($topics): void {
                foreach ($topics as $topic) {
                    DB::table('topics')
                        ->where('id', $topic->id)
                        ->whereNull('archived_at')
                        ->update([
                            'archived_at' => $topic->term_archived_at ?? now(),
                            'archived_by' => $topic->term_archived_by,
                            'archive_source' => 'academic_term',
                            'updated_at' => now(),
                        ]);
                }
            }, 'topics.id', 'id');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('topics')
            ->whereNotNull('archived_at')
            ->orderBy('id')
            ->chunkById(100, function ($topics): void {
                foreach ($topics as $topic) {
                    DB::table('question_bank_items')
                        ->where('topic_id', $topic->id)
                        ->whereNull('archived_at')
                        ->update([
                            'archived_at' => $topic->archived_at,
                            'archived_by' => $topic->archived_by,
                        ]);
                }
            });

        Schema::table('topics', function (Blueprint $table) {
            $table->dropIndex('topics_term_archive_index');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['archived_at', 'archive_source']);
        });
    }
};
