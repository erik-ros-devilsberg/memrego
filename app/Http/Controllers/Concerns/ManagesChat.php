<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ChatChanged;
use App\Http\Requests\StoreChatMessageRequest;
use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The project's one chat, shared by the agent's and the people's controllers.
 * Read state is a mark per reader (a person or an agent token): everything up to
 * `last_read_id` is read, and a mark only moves to the last message fetched, so
 * one posted meanwhile stays unread. A message tells every member (ChatChanged,
 * never a ProjectChanged); a person's read tells only them.
 */
trait ManagesChat
{
    /**
     * The project's chat as an agent reads it, oldest first: all of it, or what
     * anyone but this agent posted since its mark (a new agent: since the token
     * was made). An agent's read tells nobody.
     *
     * @return Collection<int, ChatMessage>
     */
    protected function readAsAgent(Project $project, PersonalAccessToken $token, bool $all): Collection
    {
        $mark = ChatRead::query()->where('project_id', $project->id)->where('token_id', $token->id)->first();

        $messages = $this->chat($project)
            ->when(! $all && $mark !== null, fn ($query) => $query->where('id', '>', $mark?->last_read_id))
            ->when(! $all && $mark === null, fn ($query) => $query->where('created_at', '>=', $token->created_at))
            ->get();
        $this->markRead($messages, ['project_id' => $project->id, 'token_id' => $token->id], $mark);

        return $all ? $messages : $messages->reject(fn (ChatMessage $message) => $message->token_id === $token->id)->values();
    }

    /**
     * The whole chat as a person reads it, oldest first; it becomes read by
     * them, and their other tabs are told when something did.
     *
     * @return Collection<int, ChatMessage>
     */
    protected function readAsPerson(Project $project, User $reader): Collection
    {
        $mark = ChatRead::query()->where('project_id', $project->id)->where('user_id', $reader->id)->first();
        $messages = $this->chat($project)->get();

        if ($this->markRead($messages, ['project_id' => $project->id, 'user_id' => $reader->id], $mark)
            && $this->unreadQuery($project, $reader, (int) $mark?->last_read_id)->exists()) {
            ChatChanged::send($project, $reader);
        }

        return $messages;
    }

    /**
     * How many messages are new to this person: after their mark, and not
     * their own (their agents' messages count: someone else wrote them).
     */
    protected function unreadFor(Project $project, User $reader): int
    {
        $mark = ChatRead::query()->where('project_id', $project->id)->where('user_id', $reader->id)->value('last_read_id');

        return $this->unreadQuery($project, $reader, (int) $mark)->count();
    }

    protected function postAsPerson(StoreChatMessageRequest $request, Project $project, User $author): ChatMessage
    {
        return $this->post($project, $request->validated() + ['user_id' => $author->id, 'sender' => ChatMessage::HUMAN]);
    }

    /**
     * An agent's message: its owner is the person, the token's name the agent.
     */
    protected function postAsAgent(StoreChatMessageRequest $request, Project $project, PersonalAccessToken $token): ChatMessage
    {
        return $this->post($project, $request->validated() + [
            'user_id' => $token->tokenable_type === User::class ? $token->tokenable_id : null,
            'token_id' => $token->id,
            'agent_name' => $token->name,
            'sender' => ChatMessage::AGENT,
        ]);
    }

    /**
     * Remove the project's messages up to and including one, for every reader,
     * and tell the members. Read marks stay: a mark is the last message read,
     * so what is left counts as before. Returns how many went.
     */
    protected function clearThrough(Project $project, int $through): int
    {
        $messages = ChatMessage::query()->where('project_id', $project->id)->where('id', '<=', $through)->get();
        DB::transaction(fn () => $messages->each(fn (ChatMessage $message) => $message->delete()));
        if ($messages->isNotEmpty()) {
            ChatChanged::send($project);
        }

        return $messages->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function post(Project $project, array $attributes): ChatMessage
    {
        $message = ChatMessage::create($attributes + ['project_id' => $project->id]);
        ChatChanged::send($project);

        return $message->load('user');
    }

    /**
     * @return Builder<ChatMessage>
     */
    private function chat(Project $project): Builder
    {
        return ChatMessage::query()->with('user')->where('project_id', $project->id)->orderBy('id');
    }

    /**
     * @return Builder<ChatMessage>
     */
    private function unreadQuery(Project $project, User $reader, int $after): Builder
    {
        return ChatMessage::query()
            ->where('project_id', $project->id)
            ->where('id', '>', $after)
            ->where(fn ($query) => $query->where('sender', ChatMessage::AGENT)->orWhere('user_id', '!=', $reader->id)->orWhereNull('user_id'));
    }

    /**
     * Move the reader's mark to the last message fetched. Whether it moved.
     *
     * @param  Collection<int, ChatMessage>  $messages
     * @param  array<string, int>  $reader
     */
    private function markRead(Collection $messages, array $reader, ?ChatRead $mark): bool
    {
        $last = $messages->max('id');
        if (! is_int($last) || $last <= (int) $mark?->last_read_id) {
            return false;
        }
        ChatRead::query()->updateOrCreate($reader, ['last_read_id' => $last]);

        return true;
    }
}
