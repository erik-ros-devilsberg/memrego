<?php

namespace App\Events;

use App\Jobs\SendProjectChanged;
use App\Live\LiveMessages;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\LiveUpdate;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

use function Illuminate\Support\enum_value;

/**
 * Live updates: what one API call changed in a project (the project itself
 * included: its edits and its members). Each write endpoint
 * calls `send` once, after its saves, with the items it changed, the root
 * first. Every user who may see some of them (by the same policies as the
 * API) gets one notification on their private channel (`user.{id}`) listing
 * those items (type, id, deleted, updated_at and what addresses them) and
 * readable messages, never the items: the SPA fetches what it does not hold.
 * The save answers at once: who hears what, and the push, run on the queue
 * (SendProjectChanged), skipping the tab that saved.
 */
class ProjectChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /**
     * @param  int[]  $recipients
     * @param  array<string, mixed>  $payload
     */
    public function __construct(private array $recipients, private array $payload) {}

    /**
     * Tell who may see them that these items changed. Pass each model as it
     * was saved (or deleted), so it still knows what changed; lists and
     * collections are flattened, and an item listed twice counts once. Queued
     * after the surrounding transaction commits.
     *
     * @param  Model|iterable<Model>  ...$items
     */
    public static function send(Project $project, Model|iterable ...$items): void
    {
        $changes = [];
        foreach (collect($items)->flatten() as $item) {
            $change = self::change($item);
            $changes[$change['key']] ??= $change;
        }
        if ($changes === []) {
            return;
        }

        $socket = Broadcast::socket();
        DB::afterCommit(fn () => self::queue($project, array_values($changes), $socket));
    }

    /**
     * Tell a member who was just removed that the project is gone for them:
     * they no longer see it, so `send` does not reach them.
     */
    public static function sendRemoved(Project $project, User $user): void
    {
        $change = self::change($project);
        $wire = ['deleted' => true] + $change['wire'];
        $event = new self([$user->id], [
            'project' => $project->slug,
            'messages' => ["Removed from project \"{$project->name}\""],
            'changes' => [$wire],
        ]);

        DB::afterCommit(fn () => LiveUpdate::send($event));
    }

    /**
     * Tell both projects that a request moved: the source's members that it is
     * gone (deleted), the target's that it arrived (created). Two notifications,
     * one per project, so a member of both hears it twice. Gated on the projects,
     * not the request: after the move the request's own `view` would shut out the
     * source's members.
     */
    public static function sendMoved(Submission $request, Project $from, Project $to): void
    {
        $change = self::change($request);
        $gone = ['action' => 'deleted', 'gate' => $from, 'wire' => ['deleted' => true] + $change['wire']] + $change;
        $arrived = ['action' => 'created', 'gate' => $to] + $change;

        $socket = Broadcast::socket();
        DB::afterCommit(function () use ($from, $to, $gone, $arrived, $socket) {
            self::queue($from, [$gone], $socket);
            self::queue($to, [$arrived], $socket);
        });
    }

    /**
     * Queue the push. Queuing never fails the save: a queue that cannot take
     * it (or the sync queue, which runs it at once and rethrows after the job
     * has logged its failure) is logged and the request goes on.
     *
     * @param  array<int, array<string, mixed>>  $changes
     */
    private static function queue(Project $project, array $changes, ?string $socket): void
    {
        try {
            Bus::dispatch(new SendProjectChanged($project, $changes, $socket));
        } catch (Throwable $e) {
            Log::warning('Live update not queued', ['event' => 'project.changed', 'project' => $project->slug, 'error' => $e->getMessage()]);
        }
    }

    /**
     * One notification per user, with what that user may see. Users who see
     * the same items share one broadcast. Run by the queued SendProjectChanged;
     * `socket` is the saving tab's, which the push skips.
     *
     * @param  array<int, array<string, mixed>>  $changes
     */
    public static function broadcastTo(Project $project, array $changes, ?string $socket = null): void
    {
        $users = $project->users()->get()
            ->merge(User::where('is_admin', true)->get())
            ->unique('id');

        $groups = [];
        foreach ($users as $user) {
            $visible = array_values(array_filter($changes, fn ($change) => $user->can('view', $change['gate'])));
            if ($visible === []) {
                continue;
            }
            $key = implode(',', array_column($visible, 'key'));
            $groups[$key]['users'][] = $user->id;
            $groups[$key]['changes'] = $visible;
        }

        foreach ($groups as $group) {
            $event = new self($group['users'], [
                'project' => $project->slug,
                'messages' => LiveMessages::for($group['changes']),
                'changes' => array_column($group['changes'], 'wire'),
            ]);
            $event->socket = $socket;
            // Off the request: a failure throws, so the queue tries again.
            broadcast($event);
        }
    }

    /**
     * What a saved item tells: taken now, while the model still knows whether
     * it was created, deleted or had its status changed.
     *
     * @return array<string, mixed>
     */
    private static function change(Model $item): array
    {
        $type = match (true) {
            $item instanceof Project => 'project',
            $item instanceof Sprint => 'sprint',
            $item instanceof UserStory => 'story',
            $item instanceof WorkPackage => 'work_package',
            $item instanceof Submission => 'request',
            $item instanceof Roadmap => 'roadmap',
            $item instanceof Milestone => 'milestone',
            default => throw new LogicException('No change type for '.$item::class),
        };
        $action = match (true) {
            ! $item->exists => 'deleted',
            $item->wasRecentlyCreated => 'created',
            default => 'updated',
        };

        // What addresses the item in the SPA: a story or sprint by slug, a work
        // package under its sprint (and its story, whose row the sprint page marks),
        // a milestone under its roadmap.
        $wire = ['type' => $type, 'id' => $item->id] + match ($type) {
            'project', 'story', 'sprint' => ['slug' => $item->slug],
            'work_package' => ['sprint' => $item->sprint->slug, 'story' => $item->story?->slug],
            'milestone' => ['roadmap' => $item->roadmap_id],
            default => [],
        } + [
            'deleted' => $action === 'deleted',
            'updated_at' => $item->updated_at?->toJSON(),
        ];

        return [
            'key' => "{$type}:{$item->id}",
            'type' => $type,
            'action' => $action,
            'title' => $item instanceof Sprint || $item instanceof Project || $item instanceof Roadmap ? $item->name : $item->title,
            // A roadmap has no status; being chosen reads as one.
            'status' => $item instanceof Roadmap ? ($item->chosen ? 'chosen' : 'no longer chosen') : ($item instanceof Milestone ? null : enum_value($item->status)),
            'status_changed' => $action === 'updated' && $item->wasChanged($item instanceof Roadmap ? 'chosen' : 'status'),
            // Who may see a work package is who may see its sprint (stakeholders do
            // not); a milestone is its roadmap's.
            'gate' => match (true) {
                $item instanceof WorkPackage => $item->sprint,
                $item instanceof Milestone => $item->roadmap,
                default => $item,
            },
            'wire' => $wire,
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

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
