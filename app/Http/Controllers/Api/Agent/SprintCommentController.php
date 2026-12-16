<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesSprintComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Http\Resources\Agent\CommentResource;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a sprint for agents: list and add, as their human. Same rules as
 * the human surface; lean payloads. Edit and delete stay on the dashboard.
 */
class SprintCommentController extends Controller
{
    use ManagesSprintComments;

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        return CommentResource::collection($this->commentsFor($project, $sprint))->response();
    }

    public function store(CommentRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        return (new CommentResource($this->addComment($request, $project, $sprint)))->response()->setStatusCode(201);
    }
}
