<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->tinyInteger('value'); // 1 = up, -1 = down
            $table->timestamps();
            // One vote per person per request: a re-vote replaces, never duplicates.
            $table->unique(['submission_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_votes');
    }
};
