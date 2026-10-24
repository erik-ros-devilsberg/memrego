<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The agent-facing sprints surface. Authorization is the token owner's own — the
 * same policies the human surface uses, judged by the owner's LIVE project role.
 * Approval is human-only: there is no approve route and the write requests refuse
 * to start a sprint, so a token can never start one or fire the approval cascade.
 * Store/update reuse the shared story-sync + status cascade so agent and human
 * sprints behave identically.
 */
class SprintController extends Controller
{
    use SyncsSprintStories;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json([
            'data' => $project->sprints()
                ->withCount('stories')
                ->orderBy('slug')
                ->get(),
        ]);
    }

    public function show(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json(['data' => $sprint->load('stories')->toArray() + [
            'definition_of_done' => $project->definition_of_done ?? [],
        ]]);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Sprint::class, $project]);

        $sprint = $project->sprints()->create(
            $request->safe()->except('stories') + ['shaped_by' => $request->user()->id],
        );

        $this->syncStories($sprint, $project, $request->input('stories'));
        ProjectChanged::send($project, $sprint);

        // Reload so the DB default (status `proposed`) is reflected in the response.
        return response()->json(['data' => $sprint->fresh()->load('stories')], 201);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update($request->safe()->except('stories'));

        if ($request->has('stories')) {
            $this->syncStories($sprint, $project, $request->input('stories'));
        }

        $moved = $this->cascadeStoryStatuses($sprint);
        $this->tellOwnersWhenReadyForReview($sprint);
        ProjectChanged::send($project, $sprint, $moved, Submission::followStories($moved->modelKeys()));

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    public function destroy(Request $request, Project $project, Sprint $sprint): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $sprint);

        // Full delete — unlike the human surface, which has no sprint destroy.
        $sprint->delete();
        ProjectChanged::send($project, $sprint);

        return response()->noContent();
    }

    /**
     * A project the token owner cannot view returns 404 (don't leak existence),
     * matching the human surface's read-scoping convention.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
