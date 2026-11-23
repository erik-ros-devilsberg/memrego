<?php

namespace App\Http\Resources\Agent;

use App\Models\Sprint;
use App\Models\Submission;
use App\Models\UserStory;
use Illuminate\Http\Request;

/**
 * One story read by an agent: its row plus one-line references (the agent
 * reads a story often, so the answer must not grow with the item bodies): the
 * comment count, its sprint (`$sprint`, null when there is none or the viewer
 * may not see sprints) and the requests it answers.
 *
 * @mixin UserStory
 */
class StoryDetailResource extends StoryResource
{
    public function __construct(UserStory $story, private readonly ?Sprint $sprint)
    {
        parent::__construct($story);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'comment_count' => $this->resource->comments()->count(),
            'sprint' => $this->sprint === null ? null : ['slug' => $this->sprint->slug, 'status' => $this->sprint->status],
            'submissions' => $this->resource->submissions()->orderBy('id')->get(['id', 'type', 'title', 'status'])
                ->map(fn (Submission $submission) => [
                    'id' => $submission->id,
                    'type' => $submission->type,
                    'title' => $submission->title,
                    'status' => $submission->status,
                ])->values()->all(),
        ];
    }
}
