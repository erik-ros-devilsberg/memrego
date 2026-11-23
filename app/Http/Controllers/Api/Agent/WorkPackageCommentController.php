<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesWorkPackageComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Http\Resources\Agent\WorkPackageCommentResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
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
        return WorkPackageCommentResource::collection($this->commentsFor($project, $sprint, $workPackage))->response();
    }

    public function store(CommentRequest $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        return (new WorkPackageCommentResource($this->addComment($request, $project, $sprint, $workPackage)))->response()->setStatusCode(201);
    }
}
