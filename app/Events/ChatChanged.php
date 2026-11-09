<?php

namespace App\Events;

use App\Models\Project;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A chat between a human and their agent changed: a message came in, or one was
 * read. Told to the token's owner alone, on their `user.{id}` channel, as
 * `chat.changed`. Deliberately not a ProjectChanged: a chat message shows as a
 * pill on the header's chat icon, never in the event feed. The payload names the
 * chat; the SPA fetches it.
 */
class ChatChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    public function __construct(private int $ownerId, private string $project, private int $tokenId) {}

    /**
     * Sent at once (no transaction around a chat write) and never fails the
     * write: a push server that is down is reported, not thrown.
     */
    public static function send(Project $project, PersonalAccessToken $token): void
    {
        if ($token->tokenable_type !== User::class) {
            return;
        }
        $event = new self((int) $token->tokenable_id, $project->slug, $token->id);

        // A pending broadcast sends when it is destroyed: inside rescue.
        rescue(function () use ($event) {
            broadcast($event)->toOthers();
        });
    }

    /** @return PrivateChannel[] */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->ownerId)];
    }

    public function broadcastAs(): string
    {
        return 'chat.changed';
    }

    /**
     * @return array{project: string, token_id: int}
     */
    public function broadcastWith(): array
    {
        return ['project' => $this->project, 'token_id' => $this->tokenId];
    }
}
