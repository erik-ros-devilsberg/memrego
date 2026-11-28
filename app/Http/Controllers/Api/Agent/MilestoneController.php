<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesRoadmaps;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderMilestonesRequest;
use App\Http\Requests\SaveMilestoneRequest;
use App\Http\Resources\Agent\MilestoneResource;
use App\Http\Resources\Agent\RoadmapResource;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A roadmap's milestones for agents: added at the end, edited, reordered and
 * removed by whoever may update the roadmap, as on the human surface (same
 * writes, `ManagesRoadmaps`). Every write answers the roadmap as `roadmap`;
 * adding and editing also answer the milestone as `data`.
 */
class MilestoneController extends Controller
{
    use ManagesRoadmaps;

    public function store(SaveMilestoneRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $milestone = $this->addMilestone($project, $roadmap, $request->validated());

        return $this->respondWith($request, $roadmap, $milestone, 201);
    }

    public function update(SaveMilestoneRequest $request, Project $project, Milestone $milestone): JsonResponse
    {
        $roadmap = $this->updateMilestone($project, $milestone, $request->validated());

        return $this->respondWith($request, $roadmap, $milestone);
    }

    public function destroy(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        $roadmap = $this->deleteMilestone($project, $milestone);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap)]);
    }

    public function order(OrderMilestonesRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->orderMilestones($project, $roadmap, $request->validated()['ids']);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap)]);
    }

    private function respondWith(Request $request, Roadmap $roadmap, Milestone $milestone, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => (new MilestoneResource($milestone->loadCount('comments as comment_count')))->resolve($request),
            'roadmap' => $this->roadmapRow($request, $roadmap),
        ], $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function roadmapRow(Request $request, Roadmap $roadmap): array
    {
        return (new RoadmapResource($roadmap->loadRow()))->resolve($request);
    }
}
