<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Http\Resources\RoadmapCommentResource;
use App\Models\Milestone;
use App\Models\MilestoneComment;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a roadmap or a milestone, written as story comments are: any
 * member reads and adds, the author edits, the author, a product owner or an
 * admin deletes. Every write touches the owner (its comment count moved),
 * tells it, and answers the roadmap row as `roadmap`.
 */
trait ManagesRoadmapComments
{
    use PresentsRoadmaps;

    /**
     * Newest first. The owner (and its project) is attached to each comment so
     * the delete check does not load them per row.
     */
    private function listComments(Request $request, Project $project, Roadmap|Milestone $owner): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->bindOwner($owner, $project);

        $comments = $owner->comments()->with('author')->latest()->orderByDesc('id')->get()
            ->each(fn (RoadmapComment|MilestoneComment $comment) => $this->bindComment($comment, $owner));

        return response()->json(['data' => RoadmapCommentResource::collection($comments)->resolve($request)]);
    }

    private function addComment(Request $request, Project $project, Roadmap|Milestone $owner): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);

        $comment = $owner->comments()->create($this->validatedComment($request) + [
            'user_id' => $this->actor($request)->id,
        ]);
        $owner->touch();
        ProjectChanged::send($project, $owner);

        return $this->respondWithComment($request, $project, $owner, $comment, 201);
    }

    private function editComment(Request $request, Project $project, Roadmap|Milestone $owner, RoadmapComment|MilestoneComment $comment): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->authorize('update', $comment);

        $comment->update($this->validatedComment($request) + ['edited_at' => now()]);
        $owner->touch();
        ProjectChanged::send($project, $owner);

        return $this->respondWithComment($request, $project, $owner, $comment);
    }

    private function removeComment(Request $request, Project $project, Roadmap|Milestone $owner, RoadmapComment|MilestoneComment $comment): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->bindOwner($owner, $project);
        $this->bindComment($comment, $owner);
        $this->authorize('delete', $comment);

        $comment->delete();
        $owner->touch();
        ProjectChanged::send($project, $owner);

        return response()->json(['roadmap' => $this->roadmapRow($request, $this->roadmapOf($owner), $project)]);
    }

    /**
     * Plain text, trimmed by the global TrimStrings middleware (so a
     * whitespace-only body arrives empty and fails `required`).
     *
     * @return array{body: string}
     */
    private function validatedComment(Request $request): array
    {
        return $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);
    }

    private function respondWithComment(Request $request, Project $project, Roadmap|Milestone $owner, RoadmapComment|MilestoneComment $comment, int $status = 200): JsonResponse
    {
        $this->bindOwner($owner, $project);
        $this->bindComment($comment, $owner)->load('author');

        return response()->json([
            'data' => (new RoadmapCommentResource($comment))->resolve($request),
            'roadmap' => $this->roadmapRow($request, $this->roadmapOf($owner), $project),
        ], $status);
    }

    private function roadmapOf(Roadmap|Milestone $owner): Roadmap
    {
        return $owner instanceof Roadmap ? $owner : $owner->roadmap;
    }

    private function bindOwner(Roadmap|Milestone $owner, Project $project): void
    {
        $this->roadmapOf($owner)->setRelation('project', $project);
    }

    private function bindComment(RoadmapComment|MilestoneComment $comment, Roadmap|Milestone $owner): RoadmapComment|MilestoneComment
    {
        return $comment->setRelation($owner instanceof Roadmap ? 'roadmap' : 'milestone', $owner);
    }
}
