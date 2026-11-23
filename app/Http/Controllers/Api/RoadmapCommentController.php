<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesRoadmapComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a roadmap, human-only (session surface). The rules are
 * ManagesRoadmapComments'.
 */
class RoadmapCommentController extends Controller
{
    use ManagesRoadmapComments;

    public function index(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        return $this->listComments($request, $project, $roadmap);
    }

    public function store(CommentRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        return $this->addComment($request, $project, $roadmap);
    }

    public function update(CommentRequest $request, Project $project, Roadmap $roadmap, RoadmapComment $comment): JsonResponse
    {
        return $this->editComment($request, $project, $roadmap, $comment);
    }

    public function destroy(Request $request, Project $project, Roadmap $roadmap, RoadmapComment $comment): JsonResponse
    {
        return $this->removeComment($request, $project, $roadmap, $comment);
    }
}
