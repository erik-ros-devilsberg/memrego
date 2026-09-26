<?php

namespace App\Http\Resources;

use App\Models\WorkPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a sprint work package on the human surface. The `can` block tells the
 * SPA which controls to offer this viewer; assignment rights depend on the target,
 * so they are not flagged here — the API answers 403/422 on the attempt.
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
            ],
        ];
    }
}
