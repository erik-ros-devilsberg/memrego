<?php

namespace App\Http\Resources\Agent;

use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The agent's sprint row: the sprint's own fields, listed one by one, with
 * `stories_count` in a list and its stories after a write.
 *
 * @mixin Sprint
 */
class SprintResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'slug' => $this->slug,
            'name' => $this->name,
            'goal' => $this->goal,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'risks' => $this->risks,
            'status' => $this->status,
            'shaped_by' => $this->shaped_by,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,
            'closed_by' => $this->closed_by,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'stories_count' => $this->whenCounted('stories'),
            'stories' => StoryResource::collection($this->whenLoaded('stories')),
        ];
    }
}
