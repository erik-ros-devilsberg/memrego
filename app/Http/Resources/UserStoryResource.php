<?php

namespace App\Http\Resources;

use App\Models\UserStory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a user story, shared by the story index/show and the vote
 * endpoints so every surface returns the same object. Carries a `can` block so
 * the SPA renders read-only vs editable from the policy, plus the vote tally
 * (`up_votes`/`down_votes`), the viewer's own `my_vote`, and `comment_count`.
 *
 * The engagement fields default to a clean zero/null when the model was not
 * hydrated with {@see UserStory::scopeWithEngagementFor()} / loadEngagementFor(), so any caller is
 * safe; the story controllers hydrate before presenting.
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

        $data = $this->resource->toArray();
        // The `votes` relation is loaded constrained to the viewer only, purely
        // to derive `my_vote` — it is not part of the payload.
        unset($data['votes']);

        return $data + [
            'up_votes' => (int) ($this->up_votes ?? 0),
            'down_votes' => (int) ($this->down_votes ?? 0),
            'my_vote' => $this->myVoteDirection(),
            'comment_count' => (int) ($this->comment_count ?? 0),
            // How many requests this story answers.
            'request_count' => (int) ($this->request_count ?? 0),
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
                // Accepting against the Definition of Done (the story page offers it).
                'accept' => (bool) $user?->can('accept', $this->resource),
            ],
        ];
    }
}
