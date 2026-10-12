<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesWorkPackages;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkPackageResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sprint work packages on the human (session) surface. The rules live in
 * ManagesWorkPackages + WorkPackagePolicy, shared with the agent surface; this
 * controller adds the 404-for-non-members guard and the `can`-carrying payload.
 */
class WorkPackageController extends Controller
{
    use ManagesWorkPackages;

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json([
            'data' => WorkPackageResource::collection($this->workPackagesFor($project, $sprint))->resolve($request),
            'meta' => ['can_create' => $request->user()->can('create', [WorkPackage::class, $sprint])],
        ]);
    }

    public function store(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->createWorkPackage($request, $project, $sprint);

        return (new WorkPackageResource($workPackage->load('assignee')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->updateWorkPackage($request, $project, $sprint, $workPackage);

        return (new WorkPackageResource($workPackage->load('assignee')))->response();
    }

    public function assign(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->assignWorkPackage($request, $project, $sprint, $workPackage);

        return (new WorkPackageResource($workPackage))->response();
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): Response
    {
        $this->guardProjectVisible($request, $project);
        $sprint->setRelation('project', $project);
        $workPackage->setRelation('sprint', $sprint);
        $this->authorize('delete', $workPackage);

        $workPackage->delete();

        return response()->noContent();
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
