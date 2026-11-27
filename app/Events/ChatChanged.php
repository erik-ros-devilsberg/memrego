<?php

namespace App\Events;

use App\Models\Project;
use App\Models\User;
use App\Support\LiveUpdate;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A project's chat changed: a message came in (every member is told), or a
 * person read it (only they are told, for their other tabs' pill). On each
 * person's `user.{id}` channel, as `chat.changed`. Deliberately not a
 * ProjectChanged: a chat message shows as a pill on the header's chat icon,
 * never in the event feed. The payload names the project; the SPA fetches.
 */
class ChatChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /**
     * @param  list<int>  $userIds
     */
    public function __construct(private array $userIds, private string $project) {}

    /**
     * Sent at once (no transaction around a chat write) and never fails the
     * write: a push server that is down is reported, not thrown. Without a
     * reader, every member of the project is told.
     */
    public static function send(Project $project, ?User $reader = null): void
    {
        $userIds = $reader !== null
            ? [$reader->id]
            : array_values($project->users()->pluck('users.id')->map(fn ($id) => (int) $id)->all());
        if ($userIds === []) {
            return;
        }

        LiveUpdate::send(new self($userIds, $project->slug));
    }

    /** @return PrivateChannel[] */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('user.'.$id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'chat.changed';
    }

    /**
     * @return array{project: string}
     */
    public function broadcastWith(): array
    {
        return ['project' => $this->project];
    }
}
