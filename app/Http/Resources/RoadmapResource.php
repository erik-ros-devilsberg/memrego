<?php

namespace App\Http\Resources;

use App\Models\Roadmap;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The roadmap row: one shape on every endpoint that returns a roadmap, its
 * milestones in order included, so the SPA replaces a row with any response.
 * Hydrate with {@see Roadmap::scopeWithRow()} / loadRow().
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
        $user = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'chosen' => $this->chosen,
            'created_by' => $this->created_by,
            'created_by_name' => $this->creator?->name,
            'comment_count' => (int) ($this->comment_count ?? 0),
            'milestones' => MilestoneResource::collection($this->milestones)->resolve($request),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
                'choose' => (bool) $user?->can('choose', $this->resource),
            ],
        ];
    }
}
