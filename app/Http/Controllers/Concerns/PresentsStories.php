<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Resources\UserStoryResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\UserStory;
use Illuminate\Http\Request;

/**
 * The story row and the story's requests, shared by every dashboard controller
 * that returns a story (stories, votes, comments), so each returns the same row.
 */
trait PresentsStories
{
    use PresentsRequests;

    /**
     * The story row, hydrated for the viewer.
     *
     * @return array<string, mixed>
     */
    protected function storyRow(Request $request, UserStory $story): array
    {
        $story->loadRowFor($request->user()->id, $this->seesSprints($request, $story));

        return (new UserStoryResource($story))->resolve($request);
    }

    /**
     * The story's requests, complete, in the requests endpoint's shape: a write
     * that moves the story's status moves them too (Submission::followStories),
     * so the writer's tab takes them from the response.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function storyRequests(Request $request, UserStory $story): array
    {
        return $story->submissions()
            ->with(['userStory', 'submitter:id,name', 'images'])
            ->latest()
            ->get()
            ->map(fn (Submission $submission) => $this->presentRequest($request, $submission->setRelation('project', $story->project)))
            ->all();
    }

    /**
     * Several stories of the project as story rows, in slug order, and all of
     * their requests, complete: what a sprint write moved (or a sprint show
     * holds), for the writer's tab to apply to its stores. Constant in queries.
     *
     * @param  array<int, int>  $storyIds
     * @return array{stories: array<int, array<string, mixed>>, requests: array<int, array<string, mixed>>}
     */
    protected function storiesWithRequests(Request $request, Project $project, array $storyIds): array
    {
        $stories = $project->stories()
            ->withRowFor($request->user()->id, $request->user()->can('viewSprints', [Sprint::class, $project]))
            ->whereKey($storyIds)
            ->orderBy('slug')
            ->get()
            ->each(fn (UserStory $story) => $story->setRelation('project', $project));

        $requests = Submission::whereIn('user_story_id', $storyIds)
            ->with(['userStory', 'submitter:id,name', 'images'])
            ->latest()
            ->get()
            ->map(fn (Submission $submission) => $this->presentRequest($request, $submission->setRelation('project', $project)));

        return [
            'stories' => UserStoryResource::collection($stories)->resolve($request),
            'requests' => $requests->all(),
        ];
    }

    /** Whether the viewer sees sprints (a stakeholder does not). */
    protected function seesSprints(Request $request, UserStory $story): bool
    {
        return $request->user()->can('viewSprints', [Sprint::class, $story->project]);
    }
}
