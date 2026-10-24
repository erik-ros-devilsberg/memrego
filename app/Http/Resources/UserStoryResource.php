<?php

namespace App\Http\Resources;

use App\Models\UserStory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The story row: one shape on every surface that returns a story (index, show,
 * every write, votes, comments), so the SPA's store replaces a row with any
 * response. Built from the attributes only, so no loaded relation leaks in. Carries a `can` block so
 * the SPA renders read-only vs editable from the policy, plus the vote tally
 * (`up_votes`/`down_votes`), the viewer's own `my_vote`, and `comment_count`.
 *
 * The engagement fields, the creator's name and the sprint default to a clean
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

        $sprint = $this->resource->shownSprint();

        return $this->resource->attributesToArray() + [
            'created_by_name' => $this->resource->relationLoaded('creator') ? $this->creator?->name : null,
            'sprint' => $sprint?->only(['slug', 'name', 'status']),
            'up_votes' => (int) ($this->up_votes ?? 0),
            'down_votes' => (int) ($this->down_votes ?? 0),
            'my_vote' => $this->myVoteDirection(),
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
