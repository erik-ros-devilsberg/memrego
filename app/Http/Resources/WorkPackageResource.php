<?php

namespace App\Http\Resources;

use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a sprint work package on the human surface. The `can` block tells the
 * SPA which controls to offer this viewer. Of the assignment rights (which depend on the
 * target) it flags what the dashboard offers: claim (take it yourself, while nobody
 * has it), release (hand it back to nobody) and reassign (a product owner picks anyone,
 * on a done work package too); the API still answers 403/422. Claim and start are
 * offered only while the sprint runs.
 *
 * @mixin WorkPackage
 */
class WorkPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $running = $this->sprint->isRunning();

        return [
            'id' => $this->id,
            'sprint_id' => $this->sprint_id,
            'position' => $this->position,
            'title' => $this->title,
            'description' => $this->description,
            'checklist' => $this->checklist ?? [],
            'module' => $this->module,
            'repository' => $this->repository?->name,
            'comment_count' => $this->comments_count ?? $this->comments()->count(),
            'status' => $this->status,
            'story' => $this->story ? [
                'slug' => $this->story->slug,
                'title' => $this->story->title,
            ] : null,
            'assignee' => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
                'change_status' => (bool) $user?->can('changeStatus', $this->resource),
                // Work is taken (claimed, started) only while the sprint runs.
                'start' => $running && $this->assignee_id !== null && $this->status === WorkPackageStatus::OPEN
                    && (bool) $user?->can('changeStatus', $this->resource),
                // A done work package keeps who did it: no claim, no release.
                'claim' => $running && $user !== null && $this->assignee_id === null && $this->status !== WorkPackageStatus::DONE
                    && $user->can('assign', [$this->resource, $user]),
                'release' => $user !== null && $this->assignee_id !== null && $this->status !== WorkPackageStatus::DONE
                    && $user->can('assign', [$this->resource, null]),
                // Pick anyone as the assignee (a product owner), a done one included.
                'reassign' => (bool) $user?->can('reassign', $this->resource),
                'comment' => (bool) $user?->can('comment', $this->resource),
            ],
        ];
    }
}
