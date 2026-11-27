<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ChatChanged;
use App\Http\Requests\StoreChatMessageRequest;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Chat reads and writes shared by the agent's and the human's chat controllers.
 * A chat is a project and an agent token; each side reads what the other wrote.
 * A message posted, or messages read, tell the token's owner (ChatChanged, never
 * a ProjectChanged): their pill and their other tabs follow.
 */
trait ManagesChat
{
    /**
     * The chat, oldest first: all of it, or only what `$reader` has not read.
     * Whatever the other side sent becomes read by `$reader`.
     *
     * @return Collection<int, ChatMessage>
     */
    protected function readChat(Project $project, PersonalAccessToken $token, string $reader, bool $all = true): Collection
    {
        $messages = ChatMessage::query()->chat($project, $token)
            ->when(! $all, fn ($query) => $query->unreadBy($reader))
            ->get();

        // Only what was returned: a message sent meanwhile stays unread.
        $unread = $messages->filter(fn (ChatMessage $message) => $message->sender !== $reader && $message->read_at === null);
        $unread->each(fn (ChatMessage $message) => $message->forceFill(['read_at' => now()])->save());
        if ($unread->isNotEmpty()) {
            ChatChanged::send($project, $token);
        }

        return $messages;
    }

    /**
     * The project's chat as an agent reads it, oldest first: all of it, or what
     * anyone but this agent posted since its read mark (a new agent: since the
     * token was made). The mark moves to the last message fetched, so one
     * posted meanwhile stays unread.
     *
     * @return Collection<int, ChatMessage>
     */
    protected function readAsAgent(Project $project, PersonalAccessToken $token, bool $all): Collection
    {
        $mark = ChatRead::query()->where('project_id', $project->id)->where('token_id', $token->id)->first();

        $messages = ChatMessage::query()->with('user')
            ->where('project_id', $project->id)
            ->when(! $all && $mark !== null, fn ($query) => $query->where('id', '>', $mark?->last_read_id))
            ->when(! $all && $mark === null, fn ($query) => $query->where('created_at', '>=', $token->created_at))
            ->orderBy('id')
            ->get();

        $last = $messages->max('id');
        if (is_int($last) && $last > (int) $mark?->last_read_id) {
            ChatRead::query()->updateOrCreate(['project_id' => $project->id, 'token_id' => $token->id], ['last_read_id' => $last]);
        }

        return $all ? $messages : $messages->reject(fn (ChatMessage $message) => $message->token_id === $token->id)->values();
    }

    /**
     * An agent's message: its owner is the person, the token's name the agent.
     */
    protected function postAsAgent(StoreChatMessageRequest $request, Project $project, PersonalAccessToken $token): ChatMessage
    {
        $message = ChatMessage::create($request->validated() + [
            'project_id' => $project->id,
            'user_id' => $token->tokenable_type === User::class ? $token->tokenable_id : null,
            'token_id' => $token->id,
            'agent_name' => $token->name,
            'sender' => ChatMessage::AGENT,
        ]);
        ChatChanged::send($project, $token);

        return $message->load('user');
    }

    protected function postToChat(StoreChatMessageRequest $request, Project $project, PersonalAccessToken $token, string $sender): ChatMessage
    {
        $data = $request->validated();

        $message = ChatMessage::create($data + [
            'project_id' => $project->id,
            'token_id' => $token->id,
            'sender' => $sender,
        ]);
        ChatChanged::send($project, $token);

        return $message;
    }
}
