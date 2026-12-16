<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesSprintComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Http\Resources\CommentResource;
use App\Http\Resources\SprintResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a sprint, human (session) surface. Reading and adding are
 * ManagesSprintComments', shared with the agent surface; edit and delete go
 * through SprintCommentPolicy. A write answers the sprint row too (its comment
 * count moved), so the SPA applies it.
 */
class SprintCommentController extends Controller
{
    use ManagesSprintComments;

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        return response()->json([
            'data' => CommentResource::collection($this->commentsFor($project, $sprint))->resolve($request),
        ]);
    }

    public function store(CommentRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        return $this->respondWith($request, $this->addComment($request, $project, $sprint), $sprint, 201);
    }

    public function update(CommentRequest $request, Project $project, Sprint $sprint, SprintComment $comment): JsonResponse
    {
        $comment->setRelation('sprint', $sprint->setRelation('project', $project));
        $this->authorize('update', $comment);

        $comment->update($request->validated() + ['edited_at' => now()]);
        $this->changed($project, $sprint);

        return $this->respondWith($request, $comment->load('author'), $sprint);
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, SprintComment $comment): JsonResponse
    {
        $comment->setRelation('sprint', $sprint->setRelation('project', $project));
        $this->authorize('delete', $comment);

        $comment->delete();
        $this->changed($project, $sprint);

        return response()->json(['sprint' => $this->row($request, $sprint)]);
    }

    private function respondWith(Request $request, SprintComment $comment, Sprint $sprint, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => (new CommentResource($comment))->resolve($request),
            'sprint' => $this->row($request, $sprint),
        ], $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Request $request, Sprint $sprint): array
    {
        return (new SprintResource($sprint->loadRow()))->resolve($request);
    }
}
