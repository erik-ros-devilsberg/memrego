<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Comments on a roadmap and on a milestone, the same shape as story comments.
        foreach (['roadmap_comments' => 'roadmap_id', 'milestone_comments' => 'milestone_id'] as $table => $owner) {
            Schema::create($table, function (Blueprint $table) use ($owner) {
                $table->id();
                $table->foreignId($owner)->constrained()->cascadeOnDelete();
                // A deleted author leaves the comment behind, shown as authorless.
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->text('body'); // plain text, max 2000 chars (validated)
                // Set only when the author edits the body.
                $table->timestamp('edited_at')->nullable();
                $table->timestamps();

                $table->index([$owner, 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('milestone_comments');
        Schema::dropIfExists('roadmap_comments');
    }
};
