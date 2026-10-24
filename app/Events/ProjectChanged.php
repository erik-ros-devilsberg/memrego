<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Live updates: what one call changed in a project, as one recipient group may
 * see it (built by App\Live\LiveChanges). It goes to the private channel
 * (`user.{id}`) of each user in the group. The payload lists the changed items
 * (type, id, deleted, updated_at and what addresses them) and readable
 * messages, never the items: the SPA fetches what it does not hold yet.
 */
class ProjectChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /**
     * @param  int[]  $recipients
     * @param  array<string, mixed>  $payload
     */
    public function __construct(private array $recipients, private array $payload) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('user.'.$id), $this->recipients);
    }

    public function broadcastAs(): string
    {
        return 'project.changed';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
