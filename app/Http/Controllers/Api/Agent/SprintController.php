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
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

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

        // Work packages come as one-line references: the agent reads the sprint often,
        // so the response must not grow with the item bodies. The text of a work
        // package lives on its own resource.
        return response()->json(['data' => $sprint->load('stories')->toArray() + [
            'work_packages' => $sprint->workPackages()->with('story')->orderBy('position')->get()
                ->map(fn (WorkPackage $workPackage) => [
                    'id' => $workPackage->id,
                    'title' => $workPackage->title,
                    'status' => $workPackage->status,
                    'assignee_id' => $workPackage->assignee_id,
                    'story' => $workPackage->story?->slug,
                ])->values()->all(),
            'definition_of_done' => $project->definition_of_done ?? [],
        ]]);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Sprint::class, $project]);

        $sprint = $project->sprints()->create(
            $request->safe()->except('stories') + ['shaped_by' => $this->actor($request)->id],
        );

        $linked = $this->syncStories($sprint, $project, $request->input('stories'));
        ProjectChanged::send($project, $sprint, $linked);

        // Reload so the DB default (status `proposed`) is reflected in the response.
        return response()->json(['data' => $sprint->freshOrFail()->load('stories')], 201);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update($request->safe()->except('stories'));

        $linked = $this->syncStories($sprint, $project, $request->input('stories'));

        $moved = $this->cascadeStoryStatuses($sprint);
        $this->tellOwnersWhenReadyForReview($sprint);
        ProjectChanged::send($project, $sprint, $linked, $moved, Submission::followStories($moved->modelKeys()));

        return response()->json(['data' => $sprint->freshOrFail()->load('stories')]);
    }

    public function destroy(Request $request, Project $project, Sprint $sprint): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $sprint);

        // Full delete — unlike the human surface, which has no sprint destroy.
        // Its open stories go back to the backlog (as cancelling sends them) and
        // its work packages go with it, each deleted through the model.
        [$moved, $workPackages] = DB::transaction(function () use ($sprint) {
            $moved = $this->moveOpenStories($sprint->stories()->pluck('user_stories.id')->all(), UserStoryStatus::BACKLOG);
            $workPackages = $sprint->workPackages()->orderBy('position')->get()
                ->each(fn (WorkPackage $workPackage) => $workPackage->setRelation('sprint', $sprint)->delete());
            $sprint->delete();

            return [$moved, $workPackages];
        });
        ProjectChanged::send($project, $sprint, $moved, $workPackages, Submission::followStories($moved->modelKeys()));

        return response()->noContent();
    }

    /**
     * A project the token owner cannot view returns 404 (don't leak existence),
     * matching the human surface's read-scoping convention.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
