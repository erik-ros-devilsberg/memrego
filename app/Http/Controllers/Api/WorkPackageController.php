<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesWorkPackages;
use App\Http\Controllers\Controller;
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
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json([
            'data' => WorkPackageResource::collection($this->workPackagesFor($project, $sprint))->resolve($request),
            'meta' => ['can_create' => $this->actor($request)->can('create', [WorkPackage::class, $sprint])],
        ]);
    }

    public function show(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return $this->respondWith($request, $project, $sprint, $workPackage->setRelation('sprint', $sprint));
    }

    public function store(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->createWorkPackage($request, $project, $sprint);

        return $this->respondWith($request, $project, $sprint, $workPackage, 201);
    }

    public function update(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->updateWorkPackage($request, $project, $sprint, $workPackage);

        return $this->respondWith($request, $project, $sprint, $workPackage);
    }

    public function assign(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->assignWorkPackage($request, $project, $sprint, $workPackage);

        return $this->respondWith($request, $project, $sprint, $workPackage);
    }

    /**
     * Answers the sprint row (its counts moved); the work package is gone.
     */
    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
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
