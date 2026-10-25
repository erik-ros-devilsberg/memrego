<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\StoryVote;
use App\Models\UserStory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Up/down votes on a user story. Human-only by construction: these routes live
 * on the session surface (an agent token is rejected there), so there is no vote
 * ability to guard — any member who can see the project can vote, and a
 * non-member gets a 404 like every other project-scoped surface.
 */
class StoryVoteController extends Controller
{
    use PresentsStories;

    /**
     * Cast or change the viewer's vote. Idempotent per direction; the unique
     * (story, user) index means a re-vote replaces rather than duplicates.
     */
    public function vote(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        $story->votes()->updateOrCreate(
            ['user_id' => $request->user()->id],
            ['value' => $direction === 'up' ? StoryVote::UP : StoryVote::DOWN],
        );

        return $this->respondWith($request, $story);
    }

    /**
     * Withdraw the viewer's vote. A no-op when they have not voted.
     */
    public function withdraw(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $story->votes()->where('user_id', $request->user()->id)->first()?->delete();

        return $this->respondWith($request, $story);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }

    /**
     * Return the story with fresh vote data, matching the story index/show shape.
     */
    /**
     * The story row, the same as every other story response. A vote is part of
     * its story: touching it saves the story, so the new tally is notified.
     */
    private function respondWith(Request $request, UserStory $story): JsonResponse
    {
        // The vote count is part of the story: a vote changes the story.
        $story->touch();
        $story->setRelation('project', $request->route('project'));
        ProjectChanged::send($story->project, $story);

        return response()->json(['data' => $this->storyRow($request, $story)]);
    }
}
