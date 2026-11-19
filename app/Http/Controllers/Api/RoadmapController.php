<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsRoadmaps;
use App\Http\Controllers\Controller;
use App\Http\Resources\RoadmapResource;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A project's roadmaps: its scenarios for the future, each with its milestones.
 * Human-only (session surface; no agent route). Every member reads, product
 * owners and developers write, a product owner marks one chosen. Every write
 * answers the roadmap row and tells it.
 */
class RoadmapController extends Controller
{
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

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $this->authorize('create', [Roadmap::class, $project]);

        $roadmap = $project->roadmaps()->create($this->validated($request, true) + [
            'created_by' => $this->actor($request)->id,
        ]);
        ProjectChanged::send($project, $roadmap);

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)], 201);
    }

    public function update(Request $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $roadmap->update($this->validated($request, false));
        ProjectChanged::send($project, $roadmap);

        return response()->json(['data' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    /**
     * Its milestones go with it (the foreign key cascades).
     */
    public function destroy(Request $request, Project $project, Roadmap $roadmap): Response
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('delete', $roadmap);

        $roadmap->delete();
        ProjectChanged::send($project, $roadmap);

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

    /**
     * `chosen` is not written here: only choose and unchoose set it.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);
    }
}
