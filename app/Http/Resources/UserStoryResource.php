<?php

namespace App\Http\Resources;

use App\Models\UserStory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * The story row: one shape on every surface that returns a story (index, show,
 * every write, comments), so the SPA's store replaces a row with any
 * response. Built from the attributes only, so no loaded relation leaks in. Carries a `can` block so
 * the SPA renders read-only vs editable from the policy, plus `comment_count`.
 *
 * The comment count, the creator's name and the sprint default to a clean
 * zero/null when the model was not hydrated with {@see UserStory::scopeWithRowFor()} /
 * loadRowFor(), so any caller is safe; the story controllers hydrate before
 * presenting. `sprint` is null for a viewer who does not see sprints (the
 * controller then loads none).
 *
 * @mixin UserStory
 */
class UserStoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        $sprint = $this->resource->relationLoaded('sprint') ? $this->resource->sprint : null;

        // `sprint_id` stays out: the row names its sprint below, and only for a
        // viewer who sees sprints.
        return Arr::except($this->resource->attributesToArray(), ['sprint_id']) + [
            'created_by_name' => $this->resource->relationLoaded('creator') ? $this->creator?->name : null,
            'sprint' => $sprint?->only(['slug', 'name', 'status']),
            'comment_count' => (int) ($this->comment_count ?? 0),
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
                // Accepting against the Definition of Done (the story page offers it).
                'accept' => (bool) $user?->can('accept', $this->resource),
            ],
        ];
    }
}
