<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One chat per project for the whole team and its agents. A message names its
 * person (`user_id`: who wrote it, or the agent's owner) and, when an agent
 * wrote it, the agent by its token's name (`agent_name`, kept when the token is
 * revoked: `token_id` now nulls instead of deleting the message). Read state is
 * a mark per reader (`chat_reads`: a person or an agent token, per project).
 * Existing chats carry over, already read by every member and every token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['token_id']);
            $table->index(['project_id', 'id']);
            $table->dropIndex(['project_id', 'token_id', 'id']);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->unsignedBigInteger('token_id')->nullable()->change();
            $table->foreign('token_id')->references('id')->on('personal_access_tokens')->nullOnDelete();
            $table->string('agent_name')->nullable()->after('token_id');
        });

        // Each message's person is the token's owner; an agent message keeps
        // the token's name, a human one no longer needs the token.
        DB::table('chat_messages')->orderBy('id')->each(function (object $message) {
            $token = DB::table('personal_access_tokens')->where('id', $message->token_id)->first();
            $owner = $token !== null && $token->tokenable_type === 'App\\Models\\User' ? (int) $token->tokenable_id : null;
            $agent = $message->sender === 'agent';

            DB::table('chat_messages')->where('id', $message->id)->update([
                'user_id' => $owner,
                'agent_name' => $agent ? $token?->name : null,
                'token_id' => $agent ? $message->token_id : null,
            ]);
        });

        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // One of the two: the person, or the agent token, that read.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('personal_access_tokens')->cascadeOnDelete();
            // Everything up to this message id is read.
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'user_id']);
            $table->unique(['project_id', 'token_id']);
        });

        // Existing chats start read by every member and every token on them.
        $last = DB::table('chat_messages')->groupBy('project_id')->selectRaw('project_id, max(id) as last_id')->pluck('last_id', 'project_id');
        foreach ($last as $projectId => $lastId) {
            $now = now();
            foreach (DB::table('project_user')->where('project_id', $projectId)->pluck('user_id') as $userId) {
                DB::table('chat_reads')->insert(['project_id' => $projectId, 'user_id' => $userId, 'last_read_id' => $lastId, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach (DB::table('chat_messages')->where('project_id', $projectId)->whereNotNull('token_id')->distinct()->pluck('token_id') as $tokenId) {
                DB::table('chat_reads')->insert(['project_id' => $projectId, 'token_id' => $tokenId, 'last_read_id' => $lastId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');

        // A chat was a project and a token: a message without one cannot go back.
        DB::table('chat_messages')->whereNull('token_id')->where('sender', 'agent')->delete();
        DB::table('chat_messages')->whereNull('token_id')->orderBy('id')->each(function (object $message) {
            $token = DB::table('personal_access_tokens')
                ->where('tokenable_type', 'App\\Models\\User')
                ->where('tokenable_id', $message->user_id)
                ->orderBy('id')
                ->value('id');
            $token === null
                ? DB::table('chat_messages')->where('id', $message->id)->delete()
                : DB::table('chat_messages')->where('id', $message->id)->update(['token_id' => $token]);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropForeign(['token_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('agent_name');
            $table->index(['project_id', 'token_id', 'id']);
            $table->dropIndex(['project_id', 'id']);
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('token_id')->nullable(false)->change();
            $table->foreign('token_id')->references('id')->on('personal_access_tokens')->cascadeOnDelete();
        });
    }
};
