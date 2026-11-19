<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per acceptance of a story: who accepted it, when, and which of its
 * acceptance criteria and the project's Definition of Done items were ticked.
 * The item texts are copied, so the record stays true when either list later
 * changes. A story accepted, reopened and accepted again has two rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_story_id')->constrained('user_stories')->cascadeOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('criteria');
            $table->json('definition_of_done');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_acceptances');
    }
};
