<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_packages', function (Blueprint $table) {
            // The story this work package delivers, one of its sprint's stories
            // (checked on write). Optional: migrated tasks and chores have none.
            $table->foreignId('user_story_id')
                ->nullable()
                ->after('sprint_id')
                ->constrained('user_stories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_story_id');
        });
    }
};
