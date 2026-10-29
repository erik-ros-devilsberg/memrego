<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Votes moved from stories to requests: what people ask for, not how we plan
 * to build it. The story votes are dropped with their table; `down()` brings
 * the empty table back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('story_votes');
    }

    public function down(): void
    {
        Schema::create('story_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_story_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->tinyInteger('value'); // 1 = up, -1 = down
            $table->timestamps();
            $table->unique(['user_story_id', 'user_id']);
        });
    }
};
