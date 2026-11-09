<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One message in the turn-based chat between a human and their agent. A chat is
 * a project and an agent token: the agent reports its progress there each turn,
 * the human replies between turns. Questions about the work go to story and
 * work package comments, not here. `read_at` is when the other side read it.
 *
 * @property int $id
 * @property int $project_id
 * @property int $token_id
 * @property string $sender
 * @property string $body
 * @property Carbon|null $read_at
 */
#[Fillable(['project_id', 'token_id', 'sender', 'body', 'read_at'])]
class ChatMessage extends Model
{
    public const AGENT = 'agent';

    public const HUMAN = 'human';

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<PersonalAccessToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'token_id');
    }

    /**
     * One chat: a project and an agent token, oldest first.
     *
     * @param  Builder<ChatMessage>  $query
     */
    public function scopeChat(Builder $query, Project $project, PersonalAccessToken $token): void
    {
        $query->where('project_id', $project->id)->where('token_id', $token->id)->orderBy('id');
    }

    /**
     * The messages a side has not read yet: those the other side sent.
     *
     * @param  Builder<ChatMessage>  $query
     */
    public function scopeUnreadBy(Builder $query, string $reader): void
    {
        $query->where('sender', $reader === self::AGENT ? self::HUMAN : self::AGENT)->whereNull('read_at');
    }

    /**
     * @return array{id: int, sender: string, body: string, created_at: mixed, read_at: mixed}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'sender' => $this->sender,
            'body' => $this->body,
            'created_at' => $this->created_at,
            'read_at' => $this->read_at,
        ];
    }
}
