<?php

namespace App\Http\Resources\Agent;

use App\Models\WorkPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The agent's work package: its fields plus its sprint's slug, so a
 * project-wide list tells the agent where each one lives. The sprint must be
 * attached (the controllers bind it).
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
        return [
            'id' => $this->id,
            'sprint' => $this->sprint->slug,
            'sprint_id' => $this->sprint_id,
            'position' => $this->position,
            'title' => $this->title,
            'description' => $this->description,
            'checklist' => $this->checklist ?? [],
            'module' => $this->module,
            'repository' => $this->repository?->name,
            'comment_count' => $this->comments_count ?? $this->resource->comments()->count(),
            'status' => $this->status,
            'story' => $this->story?->slug,
            'assignee' => $this->assignee === null ? null : ['id' => $this->assignee->id, 'name' => $this->assignee->name],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
