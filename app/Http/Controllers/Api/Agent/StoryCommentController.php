<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesStoryComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Http\Resources\Agent\CommentResource;
use App\Models\Project;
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
        return CommentResource::collection($this->commentsFor($project, $story))->response();
    }

    public function store(CommentRequest $request, Project $project, UserStory $story): JsonResponse
    {
        return (new CommentResource($this->addComment($request, $project, $story)))->response()->setStatusCode(201);
    }
}
