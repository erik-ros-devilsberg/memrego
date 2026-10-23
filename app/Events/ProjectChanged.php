<?php

namespace App\Events;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Database\Eloquent\Model;

/**
 * Live updates: a sprint, story, work package or request was created, updated
 * or deleted. It goes to the private channel (`user.{id}`) of every user the
 * API would show the item to, decided by the same policies, so a user hears
 * each project with the role they hold there. The payload says what changed,
 * not the item itself: the SPA fetches it through the API, unless it already
 * holds the item with this `updated_at`.
 */
class ProjectChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /** @var int[] */
    private array $recipients;

    private array $payload;

    public function __construct(Model $item, string $action)
    {
        $project = $this->projectOf($item);
        // Who may see a work package is who may see its sprint (stakeholders do not).
        $gate = $item instanceof WorkPackage ? $item->sprint : $item;

        $this->recipients = $project->users()->get()
            ->merge(User::where('is_admin', true)->get())
            ->unique('id')
            ->filter(fn (User $user) => $user->can('view', $gate))
            ->pluck('id')->values()->all();

        $this->payload = [
            'project' => $project->slug,
            'kind' => $this->kindOf($item),
            'action' => $action,
            'id' => $item->id,
            'slug' => $item->slug ?? null,
            'title' => $item instanceof Sprint ? $item->name : ($item instanceof WorkPackage ? $item->text : $item->title),
            'status' => $item->status,
            'status_changed' => $action === 'updated' && $item->wasChanged('status'),
            'sprint' => match (true) {
                $item instanceof Sprint => $item->slug,
                $item instanceof WorkPackage => $item->sprint->slug,
                default => null,
            },
            'story' => $item instanceof WorkPackage ? $item->story?->slug : null,
            // A tab that already holds the item at this version skips fetching it.
            'updated_at' => $item->updated_at?->toJSON(),
        ];
    }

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

    private function projectOf(Model $item): Project
    {
        return $item instanceof WorkPackage ? $item->sprint->project : $item->project;
    }

    private function kindOf(Model $item): string
    {
        return match (true) {
            $item instanceof Sprint => 'sprint',
            $item instanceof UserStory => 'story',
            $item instanceof WorkPackage => 'work_package',
            $item instanceof Submission => 'request',
        };
    }
}
