<?php

namespace App\Http\Resources;

use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a sprint work package on the human surface. The `can` block tells the
 * SPA which controls to offer this viewer. Of the assignment rights (which depend on the
 * target) it flags the two the dashboard offers: claim (take it yourself, while nobody
 * has it) and release (hand it back to nobody); the API still answers 403/422.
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

        return [
            'id' => $this->id,
            'sprint_id' => $this->sprint_id,
            'position' => $this->position,
            'text' => $this->text,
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
                'claim' => $user !== null && $this->assignee_id === null
                    && $user->can('assign', [$this->resource, $user]),
                // A done work package stays with whoever did it: releasing would reopen it.
                'release' => $user !== null && $this->assignee_id !== null && $this->status !== WorkPackageStatus::DONE
                    && $user->can('assign', [$this->resource, null]),
            ],
        ];
    }
}
