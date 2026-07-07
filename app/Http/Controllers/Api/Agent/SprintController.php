<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\StoreSprintRequest;
use App\Http\Requests\Agent\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The agent-facing sprints surface. Gated purely by token abilities (no
 * membership policy), with lean payloads. Approval is human-only: there is no
 * approve route and the write requests reject `status=approved`, so the
 * approval cascade can never fire from a token. Store/update reuse the shared
 * story-sync + status cascade so agent and human sprints behave identically.
 */
class SprintController extends Controller
{
    use SyncsSprintStories;

    public function index(Project $project): JsonResponse
    {
        return response()->json([
            'data' => $project->sprints()
                ->withCount('stories')
                ->orderBy('slug')
                ->get(),
        ]);
    }

    public function show(Project $project, Sprint $sprint): JsonResponse
    {
        return response()->json(['data' => $sprint->load('stories')]);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $sprint = $project->sprints()->create(
            $request->safe()->except('stories') + ['shaped_by' => $request->user()->id],
        );

        $this->syncStories($sprint, $project, $request->input('stories'));
        $this->cascadeStoryStatuses($sprint);

        // Reload so the DB default (status `proposed`) is reflected in the response.
        return response()->json(['data' => $sprint->fresh()->load('stories')], 201);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $sprint->update($request->safe()->except('stories'));

        if ($request->has('stories')) {
            $this->syncStories($sprint, $project, $request->input('stories'));
        }

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    public function destroy(Project $project, Sprint $sprint): Response
    {
        // Full delete — unlike the human surface, which has no sprint destroy.
        $sprint->delete();

        return response()->noContent();
    }
}
