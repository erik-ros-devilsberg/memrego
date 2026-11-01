<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Submission;
use App\Models\SubmissionImage;
use Illuminate\Http\Request;

/**
 * The read shape of a request. The dashboard's shape (`presentRequest`) is one
 * row everywhere it is returned: the requests endpoints and every story write
 * that changed the story's requests, so the SPA's store takes either.
 */
trait PresentsRequests
{
    /**
     * A request with a `can` block so the SPA can render read-only vs editable
     * views from the policy rather than re-deriving permissions, plus the
     * covering story as a lean nested block so the SPA can link straight to it.
     * array_merge (not `+`) so that block replaces the full relation `toArray()`
     * would otherwise emit.
     *
     * @return array<string, mixed>
     */
    protected function presentRequest(Request $request, Submission $submission): array
    {
        // A single request read or write hydrates here; a list hydrates once
        // with Submission::withRowFor().
        if (! $submission->hasRow()) {
            $submission->loadRowFor($this->actor($request)->id);
        }
        $story = $submission->loadMissing('userStory')->userStory;
        $filer = $submission->loadMissing('submitter:id,name')->submitter;

        return array_merge(collect($submission->toArray())->except(['submitter', 'images', 'votes', 'up_votes', 'down_votes', 'comment_count'])->all(), [
            // Each through its endpoint, gated by the request's `view`.
            'images' => $this->presentImages($submission, 'api.projects.submissions.images.show'),
            // Who filed it: name only, never the email.
            'filed_by' => $filer === null ? null : ['id' => $filer->id, 'name' => $filer->name],
            'up_votes' => (int) $submission->up_votes,
            'down_votes' => (int) $submission->down_votes,
            'my_vote' => $submission->myVoteDirection(),
            'comment_count' => (int) $submission->comment_count,
            'user_story' => $story === null ? null : [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
            ],
            'can' => [
                'update' => $this->actor($request)->can('update', $submission),
                'triage' => $this->actor($request)->can('triage', $submission),
                'vote' => $this->actor($request)->can('vote', $submission),
                // Offered while no story is attached; the target is the mover's choice.
                'move' => $submission->user_story_id === null && $this->actor($request)->can('move', $submission),
            ],
        ]);
    }

    /**
     * The request's images, each linked to its endpoint on the caller's surface.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function presentImages(Submission $submission, string $route): array
    {
        return $submission->loadMissing('images')->images
            ->map(fn (SubmissionImage $image) => $image->present(route($route, [$submission->project, $submission, $image])))
            ->all();
    }
}
