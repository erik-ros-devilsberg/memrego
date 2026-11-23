<?php

namespace App\Http\Controllers\Api;

use App\Actions\WorkPackages\ClaimWorkPackage;
use App\Actions\WorkPackages\MoveWorkPackage;
use App\Actions\WorkPackages\ReleaseWorkPackage;
use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesWorkPackages;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignWorkPackageRequest;
use App\Http\Requests\StoreWorkPackageRequest;
use App\Http\Requests\UpdateWorkPackageRequest;
use App\Http\Resources\SprintResource;
use App\Http\Resources\WorkPackageResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sprint work packages on the human (session) surface. The rules live in
 * ManagesWorkPackages + WorkPackagePolicy, shared with the agent surface; this
 * controller adds the 404-for-non-members guard and the `can`-carrying payload.
 * Show and every write answer the work package row and its sprint row (a
 * change moves the sprint's counts), so the SPA applies each to its store.
 */
class WorkPackageController extends Controller
{
    use ManagesWorkPackages;

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json([
            'data' => WorkPackageResource::collection($this->workPackagesFor($project, $sprint))->resolve($request),
            'meta' => ['can_create' => $this->actor($request)->can('create', [WorkPackage::class, $sprint])],
        ]);
    }

    public function show(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return $this->respondWith($request, $project, $sprint, $workPackage->setRelation('sprint', $sprint));
    }

    public function store(StoreWorkPackageRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $workPackage = $this->createWorkPackage($request, $project, $sprint);

        return $this->respondWith($request, $project, $sprint, $workPackage, 201);
    }

    public function update(UpdateWorkPackageRequest $request, Project $project, Sprint $sprint, WorkPackage $workPackage, MoveWorkPackage $move): JsonResponse
    {
        $workPackage = $this->updateWorkPackage($request, $project, $sprint, $workPackage, $move);

        return $this->respondWith($request, $project, $sprint, $workPackage);
    }

    public function assign(AssignWorkPackageRequest $request, Project $project, Sprint $sprint, WorkPackage $workPackage, ClaimWorkPackage $claim, ReleaseWorkPackage $release): JsonResponse
    {
        $workPackage = $this->assignWorkPackage($request, $project, $sprint, $workPackage, $claim, $release);

        return $this->respondWith($request, $project, $sprint, $workPackage);
    }

    /**
     * Answers the sprint row (its counts moved); the work package is gone.
     */
    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $sprint->setRelation('project', $project);
        $workPackage->setRelation('sprint', $sprint);
        $this->authorize('delete', $workPackage);

        $workPackage->delete();
        ProjectChanged::send($project, $workPackage);

        return $this->respondWith($request, $project, $sprint);
    }

    /**
     * The work package row (unless it was deleted) plus its sprint row, fresh.
     */
    private function respondWith(Request $request, Project $project, Sprint $sprint, ?WorkPackage $workPackage = null, int $status = 200): JsonResponse
    {
        $sprint->refresh()->setRelation('project', $project)->loadRow();

        return response()->json([
            ...($workPackage === null ? [] : [
                'data' => (new WorkPackageResource($workPackage->load(['assignee', 'story'])->setRelation('sprint', $sprint)))->resolve($request),
            ]),
            'sprint' => (new SprintResource($sprint))->resolve($request),
        ], $status);
    }
}
