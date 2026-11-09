<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ChatChanged;
use App\Models\ChatMessage;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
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

    protected function postToChat(Request $request, Project $project, PersonalAccessToken $token, string $sender): ChatMessage
    {
        // Plain text, trimmed by the global TrimStrings middleware (so a
        // whitespace-only body arrives empty and fails `required`).
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $message = ChatMessage::create($data + [
            'project_id' => $project->id,
            'token_id' => $token->id,
            'sender' => $sender,
        ]);
        ChatChanged::send($project, $token);

        return $message;
    }
}
