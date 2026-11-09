<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesStoryComments;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\StoryComment;
use App\Models\UserStory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a story for agents: list and add, as their human. Story comments
 * are where the product owner, the developers and their agents talk. Same rules
 * as the human surface; lean payloads. Edit and delete stay on the dashboard.
 */
class StoryCommentController extends Controller
{
    use ManagesStoryComments;

    public function index(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => $this->commentsFor($project, $story)->map(fn (StoryComment $comment) => $this->present($comment))->values(),
        ]);
    }

    public function store(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $this->present($this->addComment($request, $project, $story))], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StoryComment $comment): array
    {
        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
            'created_at' => $comment->created_at,
            'edited' => $comment->isEdited(),
        ];
    }

    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
