<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesRoadmapComments;
use App\Http\Controllers\Controller;
use App\Http\Requests\CommentRequest;
use App\Models\Milestone;
use App\Models\MilestoneComment;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a milestone, human-only (session surface). The rules are
 * ManagesRoadmapComments'.
 */
class MilestoneCommentController extends Controller
{
    use ManagesRoadmapComments;

    public function index(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        return $this->listComments($request, $project, $milestone);
    }

    public function store(CommentRequest $request, Project $project, Milestone $milestone): JsonResponse
    {
        return $this->addComment($request, $project, $milestone);
    }

    public function update(CommentRequest $request, Project $project, Milestone $milestone, MilestoneComment $comment): JsonResponse
    {
        return $this->editComment($request, $project, $milestone, $comment);
    }

    public function destroy(Request $request, Project $project, Milestone $milestone, MilestoneComment $comment): JsonResponse
    {
        return $this->removeComment($request, $project, $milestone, $comment);
    }
}
