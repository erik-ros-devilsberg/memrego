<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Controller;
use App\Http\Resources\StoryCommentResource;
use App\Models\Project;
use App\Models\StoryComment;
use App\Models\UserStory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a user story. Human-only by construction: these routes live on the
 * session surface (an agent token is rejected there). Any member who can see the
 * project may read and add comments; a non-member gets a 404 like every other
 * project-scoped surface. Edit and delete go through StoryCommentPolicy.
 */
class StoryCommentController extends Controller
{
    use PresentsStories;

    /**
     * Newest first. The bound story (and its project) is attached to each comment
     * so the policy's delete check does not reload them per row.
     */
    public function index(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $story->setRelation('project', $project);
        $comments = $story->comments()
            ->with('author')
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->each(fn (StoryComment $comment) => $comment->setRelation('userStory', $story));

        return response()->json([
            'data' => StoryCommentResource::collection($comments)->resolve($request),
        ]);
    }

    public function store(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $comment = $story->comments()->create($this->validated($request) + [
            'user_id' => $this->actor($request)->id,
        ]);
        // The comment count is part of the story: a comment changes the story.
        $story->touch();
        ProjectChanged::send($project, $story);

        return $this->respondWith($request, $comment, $project, $story, 201);
    }

    public function update(Request $request, Project $project, UserStory $story, StoryComment $comment): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $comment);

        $comment->update($this->validated($request) + ['edited_at' => now()]);
        // The comments are part of the story: an edit changes the story.
        $story->touch();
        ProjectChanged::send($project, $story);

        return $this->respondWith($request, $comment, $project, $story);
    }

    /**
     * Returns the story, whose comment count moved, as `story`.
     */
    public function destroy(Request $request, Project $project, UserStory $story, StoryComment $comment): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $story->setRelation('project', $project);
        $comment->setRelation('userStory', $story);
        $this->authorize('delete', $comment);

        $comment->delete();
        $story->touch();
        ProjectChanged::send($project, $story);

        return response()->json(['story' => $this->storyRow($request, $story)]);
    }

    /**
     * Plain text, trimmed by the global TrimStrings middleware (so a
     * whitespace-only body arrives empty and fails `required`).
     *
     * @return array{body: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }

    /**
     * The comment, plus the story row as `story`: a new comment moves the
     * story's comment count, so the SPA applies the story from the response.
     */
    private function respondWith(Request $request, StoryComment $comment, Project $project, UserStory $story, int $status = 200): JsonResponse
    {
        $story->setRelation('project', $project);
        $comment->setRelation('userStory', $story)->load('author');

        return response()->json([
            'data' => (new StoryCommentResource($comment))->resolve($request),
            'story' => $this->storyRow($request, $story),
        ], $status);
    }
}
