<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesWorkPackageComments;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a work package for agents: list and add, so agents working in
 * parallel coordinate. Same rules as the human surface; lean payloads.
 */
class WorkPackageCommentController extends Controller
{
    use ManagesWorkPackageComments;

    public function index(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => $this->commentsFor($project, $sprint, $workPackage)->map(fn (WorkPackageComment $comment) => $this->present($comment))->values(),
        ]);
    }

    public function store(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $this->present($this->addComment($request, $project, $sprint, $workPackage))], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(WorkPackageComment $comment): array
    {
        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
            'created_at' => $comment->created_at,
        ];
    }

    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
