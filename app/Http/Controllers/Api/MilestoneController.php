<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesRoadmaps;
use App\Http\Controllers\Concerns\PresentsRoadmaps;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderMilestonesRequest;
use App\Http\Requests\SaveMilestoneRequest;
use App\Http\Resources\MilestoneResource;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A roadmap's milestones: added at the end, edited, reordered and removed by
 * whoever may update the roadmap. Human surface; the agent's twin shares the
 * writes (`ManagesRoadmaps`). A milestone is addressed under its project
 * (`{milestone}` binds through the project's roadmaps), so its comment thread
 * needs no roadmap in the URL. Every write answers the roadmap row (its
 * milestones moved) as `roadmap` and tells the milestones it changed.
 */
class MilestoneController extends Controller
{
    use ManagesRoadmaps;
    use PresentsRoadmaps;

    public function store(SaveMilestoneRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $milestone = $this->addMilestone($project, $roadmap, $request->validated());

        return $this->respondWith($request, $project, $roadmap, $milestone, 201);
    }

    public function update(SaveMilestoneRequest $request, Project $project, Milestone $milestone): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap = $this->updateMilestone($project, $milestone, $request->validated());

        return $this->respondWith($request, $project, $roadmap, $milestone);
    }

    public function destroy(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap = $this->deleteMilestone($project, $milestone);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    public function order(OrderMilestonesRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->orderMilestones($project, $roadmap, $request->validated()['ids']);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    private function respondWith(Request $request, Project $project, Roadmap $roadmap, Milestone $milestone, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => (new MilestoneResource($milestone->loadCount('comments as comment_count')))->resolve($request),
            'roadmap' => $this->roadmapRow($request, $roadmap, $project),
        ], $status);
    }
}
