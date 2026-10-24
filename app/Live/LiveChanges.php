<?php

namespace App\Live;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Live updates: what one API call changed, sent as at most one notification to
 * each user who may see some of it. LiveObserver records every create, update
 * and delete here; during an HTTP request (LiveChangesPerRequest) they collect
 * and go out once, after the call succeeded. A save outside a request (a
 * console command, a test) is sent on its own, after its transaction commits.
 *
 * A notification lists, for its recipient, every changed item they may see
 * (decided by the same policies as the API) and readable messages about them.
 * Each item is listed once: the first change of the call (its root) first.
 */
class LiveChanges
{
    private bool $collecting = false;

    private bool $quiet = false;

    /** @var array<string, array<string, mixed>> keyed by `type:id`, in the order first changed */
    private array $changes = [];

    public function record(Model $item, string $action): void
    {
        if ($this->quiet) {
            return;
        }

        // Taken now, while the model still knows what changed (wasChanged).
        $change = $this->snapshot($item, $action);

        if (! $this->collecting) {
            DB::afterCommit(fn () => $this->send([$change]));

            return;
        }

        $held = $this->changes[$change['key']] ?? null;
        if ($held !== null) {
            // Created stays created; deleted wins; a status change is kept.
            $change['action'] = match (true) {
                $action === 'deleted' => 'deleted',
                $held['action'] === 'created' => 'created',
                default => $action,
            };
            $change['status_changed'] = $change['status_changed'] || $held['status_changed'];
            $change['wire']['deleted'] = $change['action'] === 'deleted';
        }
        $this->changes[$change['key']] = $change;
    }

    /**
     * Run saves that another change already communicates, without listing
     * them (a running sprint's stories moving with its stories list: the
     * sprint's response brings them).
     */
    public function quietly(callable $saves): void
    {
        $this->quiet = true;
        try {
            $saves();
        } finally {
            $this->quiet = false;
        }
    }

    /** Start collecting for one request. */
    public function begin(): void
    {
        $this->collecting = true;
        $this->changes = [];
    }

    /** End the request: send what it changed, unless it failed. */
    public function finish(bool $succeeded): void
    {
        $changes = array_values($this->changes);
        $this->collecting = false;
        $this->changes = [];

        if ($succeeded && $changes !== []) {
            DB::afterCommit(fn () => $this->send($changes));
        }
    }

    /**
     * One notification per user, per project, with what that user may see.
     * Users who see the same items share one broadcast.
     *
     * @param  array<int, array<string, mixed>>  $changes
     */
    private function send(array $changes): void
    {
        foreach (collect($changes)->groupBy(fn ($change) => $change['project']->id) as $projectChanges) {
            $project = $projectChanges->first()['project'];
            $users = $project->users()->get()
                ->merge(User::where('is_admin', true)->get())
                ->unique('id');

            $groups = [];
            foreach ($users as $user) {
                $visible = $projectChanges->filter(fn ($change) => $user->can('view', $change['gate']))->values();
                if ($visible->isEmpty()) {
                    continue;
                }
                $key = $visible->pluck('key')->implode(',');
                $groups[$key]['users'][] = $user->id;
                $groups[$key]['changes'] = $visible->all();
            }

            foreach ($groups as $group) {
                $event = new ProjectChanged($group['users'], $this->payload($project, $group['changes']));
                // A pending broadcast sends when it is destroyed: here, inside
                // rescue, so a push server that is down never fails the write.
                rescue(function () use ($event) {
                    broadcast($event)->toOthers();
                });
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $changes
     * @return array<string, mixed>
     */
    private function payload(Project $project, array $changes): array
    {
        return [
            'project' => $project->slug,
            'messages' => LiveMessages::for($changes),
            'changes' => array_map(fn ($change) => $change['wire'], $changes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Model $item, string $action): array
    {
        $type = match (true) {
            $item instanceof Sprint => 'sprint',
            $item instanceof UserStory => 'story',
            $item instanceof WorkPackage => 'work_package',
            $item instanceof Submission => 'request',
        };
        $deleted = $action === 'deleted';

        // What addresses the item in the SPA: a story or sprint by slug, a work
        // package under its sprint (and its story, whose row the sprint page marks).
        $wire = ['type' => $type, 'id' => $item->id] + match ($type) {
            'story', 'sprint' => ['slug' => $item->slug],
            'work_package' => ['sprint' => $item->sprint->slug, 'story' => $item->story?->slug],
            default => [],
        } + [
            'deleted' => $deleted,
            'updated_at' => $item->updated_at?->toJSON(),
        ];

        return [
            'key' => "{$type}:{$item->id}",
            'type' => $type,
            'action' => $action,
            'title' => $item instanceof Sprint ? $item->name : ($item instanceof WorkPackage ? $item->text : $item->title),
            'status' => $item->status,
            'status_changed' => $action === 'updated' && $item->wasChanged('status'),
            'project' => $item instanceof WorkPackage ? $item->sprint->project : $item->project,
            // Who may see a work package is who may see its sprint (stakeholders do not).
            'gate' => $item instanceof WorkPackage ? $item->sprint : $item,
            'wire' => $wire,
        ];
    }
}
