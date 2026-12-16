<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Comments on a sprint, the same shape as the other comment tables.
        Schema::create('sprint_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sprint_id')->constrained()->cascadeOnDelete();
            // A deleted author leaves the comment behind, shown as authorless.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The agent that wrote it; the name stays after the token is revoked.
            $table->foreignId('token_id')->nullable()->constrained('personal_access_tokens')->nullOnDelete();
            $table->string('agent_name')->nullable();
            $table->text('body'); // plain text, max 2000 chars (validated)
            // Set only when the author edits the body.
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['sprint_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sprint_comments');
    }
};
