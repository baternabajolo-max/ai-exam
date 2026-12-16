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
        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropForeign(['module_id']);
            $table->dropForeign(['subtopic_id']);
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('module_id')->nullable()->change();
            $table->unsignedBigInteger('subtopic_id')->nullable()->change();
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->foreign('module_id')->references('id')->on('modules')->nullOnDelete();
            $table->foreign('subtopic_id')->references('id')->on('subtopics')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropForeign(['module_id']);
            $table->dropForeign(['subtopic_id']);
        });

        DB::table('study_sessions')
            ->whereNull('module_id')
            ->orWhereNull('subtopic_id')
            ->delete();

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('module_id')->nullable(false)->change();
            $table->unsignedBigInteger('subtopic_id')->nullable(false)->change();
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->foreign('module_id')->references('id')->on('modules')->cascadeOnDelete();
            $table->foreign('subtopic_id')->references('id')->on('subtopics')->cascadeOnDelete();
        });
    }
};
