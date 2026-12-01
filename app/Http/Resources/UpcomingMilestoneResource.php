<?php

namespace App\Http\Resources;

use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A milestone on the Overview's list: when, what, and the roadmap and project
 * it belongs to (the project by slug, for the link).
 *
 * @mixin Milestone
 */
class UpcomingMilestoneResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'target_date' => $this->target_date?->format('Y-m-d'),
            // Its date has passed and it is not reached yet.
            'overdue' => $this->target_date !== null && $this->target_date->lt(today()),
            'roadmap' => ['id' => $this->roadmap->id, 'name' => $this->roadmap->name],
            'project' => ['slug' => $this->roadmap->project->slug, 'name' => $this->roadmap->project->name],
        ];
    }
}
