<?php

namespace App\Http\Resources;

use App\Models\Submission;
use App\Models\SubmissionImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a request (API: submission), the agent's and the base of
 * the dashboard's: its own fields listed one by one, so a new column or a
 * loaded relation never ships by accident. The covering story is a lean block
 * (slug, title, status); each image links to its endpoint on the caller's
 * surface (`$imageRoute`).
 *
 * @mixin Submission
 */
class SubmissionResource extends JsonResource
{
    public function __construct(Submission $submission, protected string $imageRoute = 'api.agent.projects.submissions.images.show')
    {
        parent::__construct($submission);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $story = $this->resource->loadMissing('userStory')->userStory;

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'user_id' => $this->user_id,
            'user_story_id' => $this->user_story_id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'status' => $this->status,
            'decline_reason' => $this->decline_reason,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'comment_count' => (int) ($this->comment_count ?? $this->resource->comments()->count()),
            'user_story' => $story === null ? null : [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
            ],
            'images' => $this->resource->loadMissing('images')->images
                ->map(fn (SubmissionImage $image) => $image->present(route($this->imageRoute, [$this->resource->project, $this->resource, $image])))
                ->all(),
        ];
    }
}
