<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesRoadmaps;
use App\Http\Controllers\Concerns\PresentsRoadmaps;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveRoadmapRequest;
use App\Http\Resources\RoadmapResource;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A project's roadmaps: its scenarios for the future, each with its milestones.
 * Human surface; the agent's twin shares the writes (`ManagesRoadmaps`). Every
 * member reads, product owners and developers write, a product owner marks one
 * chosen. Every write answers the roadmap row and tells it.
 */
class RoadmapController extends Controller
{
    use ManagesRoadmaps;
    use PresentsRoadmaps;

    /**
     * The chosen roadmap first, then oldest first. Constant in queries: the
     * rows get the bound project, so `can` never loads it per row.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);

        $roadmaps = $project->roadmaps()->withRow()->orderByDesc('chosen')->orderBy('id')->get()
            ->each(fn (Roadmap $roadmap) => $roadmap->setRelation('project', $project));

        return response()->json([
            'data' => RoadmapResource::collection($roadmaps)->resolve($request),
            'meta' => ['can_create' => $this->actor($request)->can('create', [Roadmap::class, $project])],
        ]);
    }

    public function show(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    public function store(SaveRoadmapRequest $request, Project $project): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap = $this->createRoadmap($this->actor($request), $project, $request->validated());

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)], 201);
    }

    public function update(SaveRoadmapRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->updateRoadmap($project, $roadmap, $request->validated());

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    public function destroy(Request $request, Project $project, Roadmap $roadmap): Response
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->deleteRoadmap($project, $roadmap);

        return response()->noContent();
    }

    /**
     * Mark the roadmap the project's chosen one. The one chosen before is
     * unmarked in the same transaction, so a project has at most one; it is
     * answered (and told) as `roadmaps`.
     */
    public function choose(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('choose', $roadmap);

        $unmarked = DB::transaction(function () use ($project, $roadmap) {
            $unmarked = $project->roadmaps()->where('chosen', true)->whereKeyNot($roadmap->id)->get()
                ->each(fn (Roadmap $other) => $other->update(['chosen' => false]));
            $roadmap->update(['chosen' => true]);

            return $unmarked;
        });
        ProjectChanged::send($project, $roadmap, $unmarked);

        return response()->json([
            'data' => $this->roadmapRow($request, $roadmap, $project),
            'roadmaps' => $unmarked->map(fn (Roadmap $other) => $this->roadmapRow($request, $other, $project))->all(),
        ]);
    }

    /**
     * Unmark it: the project then has no chosen roadmap.
     */
    public function unchoose(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('choose', $roadmap);

        $roadmap->update(['chosen' => false]);
        ProjectChanged::send($project, $roadmap);

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)]);
    }
}
