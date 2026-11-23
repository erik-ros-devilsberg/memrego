<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A roadmap's milestones: added at the end, edited, reordered and removed by
 * whoever may update the roadmap. Human-only. A milestone is addressed under
 * its project (`{milestone}` binds through the project's roadmaps), so its
 * comment thread needs no roadmap in the URL. Every write answers the roadmap
 * row (its milestones moved) as `roadmap` and tells the milestones it changed.
 */
class MilestoneController extends Controller
{
    use PresentsRoadmaps;

    public function store(SaveMilestoneRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $milestone = $roadmap->milestones()->create($request->validated() + [
            'position' => (int) $roadmap->milestones()->max('position') + 1,
        ]);
        ProjectChanged::send($project, $milestone);

        return $this->respondWith($request, $project, $roadmap, $milestone, 201);
    }

    public function update(SaveMilestoneRequest $request, Project $project, Milestone $milestone): JsonResponse
    {
        $roadmap = $this->roadmapOf($request, $project, $milestone);

        $milestone->update($request->validated());
        ProjectChanged::send($project, $milestone);

        return $this->respondWith($request, $project, $roadmap, $milestone);
    }

    public function destroy(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        $roadmap = $this->roadmapOf($request, $project, $milestone);

        $milestone->delete();
        ProjectChanged::send($project, $milestone);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    /**
     * `ids` is every milestone of the roadmap, each once, in the new order (422
     * otherwise). Only the milestones whose position moved are saved and told.
     */
    public function order(OrderMilestonesRequest $request, Project $project, Roadmap $roadmap): JsonResponse
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $ids = $request->validated()['ids'];
        $milestones = $roadmap->milestones()->get()->keyBy('id');
        $sorted = array_map('intval', $ids);
        sort($sorted);
        $held = $milestones->keys()->sort()->values()->all();
        if ($sorted !== $held) {
            throw ValidationException::withMessages(['ids' => 'Send every milestone of the roadmap, each once.']);
        }

        $moved = DB::transaction(function () use ($ids, $milestones) {
            $moved = [];
            foreach (array_values($ids) as $index => $id) {
                /** @var Milestone $milestone */
                $milestone = $milestones[(int) $id];
                $milestone->position = $index + 1;
                if ($milestone->isDirty('position')) {
                    $milestone->save();
                    $moved[] = $milestone;
                }
            }

            return $moved;
        });
        ProjectChanged::send($project, $moved);

        return response()->json(['roadmap' => $this->roadmapRow($request, $roadmap, $project)]);
    }

    /**
     * The milestone's roadmap, checked: the project visible, then the roadmap's
     * `update`.
     */
    private function roadmapOf(Request $request, Project $project, Milestone $milestone): Roadmap
    {
        $this->guardRoadmapsVisible($request, $project);
        $roadmap = $milestone->roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        return $roadmap;
    }

    private function respondWith(Request $request, Project $project, Roadmap $roadmap, Milestone $milestone, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => (new MilestoneResource($milestone->loadCount('comments as comment_count')))->resolve($request),
            'roadmap' => $this->roadmapRow($request, $roadmap, $project),
        ], $status);
    }
}
