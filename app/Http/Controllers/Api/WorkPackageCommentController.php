<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesWorkPackageComments;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkPackageCommentResource;
use App\Http\Resources\WorkPackageResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a work package, human (session) surface. The rules live in
 * ManagesWorkPackageComments, shared with the agent surface. A write answers
 * the work package row too (its comment count moved), so the SPA applies it.
 */
class WorkPackageCommentController extends Controller
{
    use ManagesWorkPackageComments;

    public function index(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => WorkPackageCommentResource::collection($this->commentsFor($project, $sprint, $workPackage))->resolve($request),
        ]);
    }

    public function store(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $comment = $this->addComment($request, $project, $sprint, $workPackage);

        return response()->json([
            'data' => (new WorkPackageCommentResource($comment))->resolve($request),
            'work_package' => $this->row($request, $workPackage),
        ], 201);
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage, WorkPackageComment $comment): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $this->deleteComment($project, $sprint, $workPackage, $comment);

        return response()->json(['work_package' => $this->row($request, $workPackage)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Request $request, WorkPackage $workPackage): array
    {
        return (new WorkPackageResource($workPackage->load(['assignee', 'story'])->loadCount('comments')))->resolve($request);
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
}
