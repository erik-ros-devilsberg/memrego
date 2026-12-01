<?php

namespace App\Http\Resources\Agent;

use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A milestone as an agent reads it, inside its roadmap and on its own writes.
 *
 * @mixin Milestone
 */
class MilestoneResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'roadmap_id' => $this->roadmap_id,
            'position' => $this->position,
            'title' => $this->title,
            'description' => $this->description,
            'target_date' => $this->target_date?->format('Y-m-d'),
            'reached' => $this->reached_at !== null,
            'reached_at' => $this->reached_at,
            'comment_count' => (int) ($this->comment_count ?? 0),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
