<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_story_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->tinyInteger('value'); // 1 = up, -1 = down
            $table->timestamps();

            // One vote per person per story: a re-vote replaces, never duplicates.
            $table->unique(['user_story_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_votes');
    }
};
