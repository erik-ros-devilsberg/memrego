<?php

namespace App\Http\Resources;

use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The dashboard's request row: the base shape plus who filed it (name only,
 * never the email), the votes and the viewer's own, and a `can` block so the
 * SPA renders from the policy. One row everywhere it is returned, so the
 * SPA's store takes any of them. The vote and comment counts come hydrated
 * (Submission::withRowFor / loadRowFor).
 *
 * @mixin Submission
 */
class DashboardSubmissionResource extends SubmissionResource
{
    public function __construct(Submission $submission, private readonly User $viewer)
    {
        parent::__construct($submission, 'api.projects.submissions.images.show');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $filer = $this->resource->loadMissing('submitter:id,name')->submitter;

        return parent::toArray($request) + [
            'filed_by' => $filer === null ? null : ['id' => $filer->id, 'name' => $filer->name],
            'up_votes' => (int) $this->up_votes,
            'down_votes' => (int) $this->down_votes,
            'my_vote' => $this->resource->myVoteDirection(),
            'can' => [
                'update' => $this->viewer->can('update', $this->resource),
                'triage' => $this->viewer->can('triage', $this->resource),
                'vote' => $this->viewer->can('vote', $this->resource),
                // Offered while no story is attached; the target is the mover's choice.
                'move' => $this->user_story_id === null && $this->viewer->can('move', $this->resource),
            ],
        ];
    }
}
