<?php

namespace App\Http\Resources\Agent;

use App\Models\Roadmap;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A roadmap as an agent reads it, its milestones in order included (the story
 * asks for them together). Lean: no `can` block. Hydrate with
 * {@see Roadmap::scopeWithRow()} / loadRow().
 *
 * @mixin Roadmap
 */
class RoadmapResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'name' => $this->name,
            'description' => $this->description,
            'chosen' => $this->chosen,
            'created_by' => $this->created_by,
            'comment_count' => (int) ($this->comment_count ?? 0),
            'milestones' => MilestoneResource::collection($this->milestones)->resolve($request),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
