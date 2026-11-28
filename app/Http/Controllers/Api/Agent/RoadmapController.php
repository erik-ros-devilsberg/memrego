<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesRoadmaps;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveRoadmapRequest;
use App\Http\Resources\Agent\RoadmapResource;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A project's roadmaps for agents, with their milestones: any member reads
 * them, product owners and developers write them, as on the human surface
 * (same writes, `ManagesRoadmaps`). Choosing a roadmap stays in the dashboard.
 */
class RoadmapController extends Controller
{
    use ManagesRoadmaps;

    /**
     * The chosen roadmap first, then oldest first.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorize('viewRoadmaps', [Roadmap::class, $project]);

        $roadmaps = $project->roadmaps()->withRow()->orderByDesc('chosen')->orderBy('id')->get();

        return response()->json(['data' => RoadmapResource::collection($roadmaps)->resolve($request)]);
    }

    public function show(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->authorize('viewRoadmaps', [Roadmap::class, $project]);

        return $this->row($request, $roadmap);
    }

    public function store(SaveRoadmapRequest $request, Project $project): JsonResponse
    {
        $roadmap = $this->createRoadmap($this->actor($request), $project, $request->validated());

        return $this->row($request, $roadmap, 201);
    }

    public function update(SaveRoadmapRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->updateRoadmap($project, $roadmap, $request->validated());

        return $this->row($request, $roadmap);
    }

    public function destroy(Request $request, Project $project, Roadmap $roadmap): Response
    {
        $this->deleteRoadmap($project, $roadmap);

        return response()->noContent();
    }

    private function row(Request $request, Roadmap $roadmap, int $status = 200): JsonResponse
    {
        return response()->json(['data' => (new RoadmapResource($roadmap->loadRow()))->resolve($request)], $status);
    }
}
