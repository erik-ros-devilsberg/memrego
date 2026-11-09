<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The turn-based chat between a human and their agent: one per project
        // per agent token. Revoking the token deletes its chat.
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('sender', 8); // 'agent' or 'human'
            $table->text('body'); // plain text, max 4000 chars (validated)
            // When the other side read it: the agent on its next turn, the human
            // on opening the chat.
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'token_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
