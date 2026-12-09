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
        Schema::table('modules', function (Blueprint $table) {
            $table->foreignId('copied_from_module_id')
                ->nullable()
                ->constrained('modules')
                ->nullOnDelete();
        });

        Schema::table('subtopics', function (Blueprint $table) {
            $table->foreignId('copied_from_subtopic_id')
                ->nullable()
                ->constrained('subtopics')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subtopics', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copied_from_subtopic_id');
        });

        Schema::table('modules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copied_from_module_id');
        });
    }
};
