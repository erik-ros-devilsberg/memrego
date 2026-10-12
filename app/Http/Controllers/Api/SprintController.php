<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveSprintRequest;
use App\Http\Requests\CloseSprintRequest;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStoryStatus;
use App\Models\WorkPackageStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SprintController extends Controller
{
    use SyncsSprintStories;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        $sprints = $this->withSummary($project->sprints())
            ->orderBy('slug')
            ->get()
            // Hand every row the already-bound project so the `can` checks don't
            // lazy-load it once per sprint.
            ->each(fn (Sprint $sprint) => $sprint->setRelation('project', $project))
            ->map(fn (Sprint $sprint) => $this->present($request, $sprint));

        return response()->json([
            'data' => $sprints,
            'meta' => ['can_create' => $request->user()->can('create', [Sprint::class, $project])],
        ]);
    }

    public function show(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json(['data' => $this->detail($request, $project, $sprint)]);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Sprint::class, $project]);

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
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update($request->safe()->except('stories'));

        if ($request->has('stories')) {
            $this->syncStories($sprint, $project, $request->input('stories'));
        }

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * The list and show shape: the sprint plus who shaped and closed it, its work
     * package counts, and what the viewer may do with it.
     *
     * @return array<string, mixed>
     */
    private function present(Request $request, Sprint $sprint): array
    {
        $user = $request->user();

        return $sprint->toArray() + [
            'shaped_by_name' => $sprint->shapedBy?->name,
            'closed_by_name' => $sprint->closedBy?->name,
            'can' => [
                'update' => $user->can('update', $sprint),
                'approve' => $user->can('approve', $sprint),
                'close' => $user->can('close', $sprint),
                // The cancel endpoint is gated by `update`.
                'cancel' => $user->can('update', $sprint),
            ],
        ];
    }

    /**
     * The show shape: the summary row plus its stories (each with its close
     * outcome) and the project's Definition of Done.
     *
     * @return array<string, mixed>
     */
    private function detail(Request $request, Project $project, Sprint $sprint): array
    {
        $summary = $this->withSummary($project->sprints())->with('stories')->findOrFail($sprint->id);

        return [
            'stories' => $summary->stories->map(fn ($story) => $story->toArray() + [
                'outcome' => $story->pivot->outcome,
            ])->values(),
            'definition_of_done' => $project->definition_of_done ?? [],
        ] + $this->present($request, $summary);
    }

    /**
     * Eager-load what present() reads, so a list costs a fixed number of queries.
     */
    private function withSummary($query)
    {
        return $query
            ->with(['shapedBy:id,name', 'closedBy:id,name'])
            ->withCount([
                'stories',
                'workPackages',
                'workPackages as work_packages_done_count' => fn ($q) => $q->where('status', WorkPackageStatus::DONE),
            ]);
    }

    /**
     * The product owner approves the plan, which starts the sprint: it moves
     * straight to in progress, records who and when, and its stories go
     * in_sprint. Only a proposed sprint is approved (ApproveSprintRequest).
     */
    public function approve(ApproveSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $sprint->update([
            'status' => SprintStatus::IN_PROGRESS,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->moveStoriesTo($sprint, UserStoryStatus::IN_SPRINT);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * The product owner closes the sprint. No choices: a story already accepted
     * is recorded as `accepted`, every other story goes back to the backlog and
     * is recorded as `returned`, and work packages stay as they are. Per-story
     * updates so the story's requests follow (model hook). The closed sprint
     * keeps its story links as history.
     */
    public function close(CloseSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        DB::transaction(function () use ($request, $sprint) {
            foreach ($sprint->stories as $story) {
                $accepted = $story->status === UserStoryStatus::DONE;

                if (! $accepted) {
                    $story->update(['status' => UserStoryStatus::BACKLOG]);
                }

                $sprint->stories()->updateExistingPivot($story->id, [
                    'outcome' => $accepted ? Sprint::OUTCOME_ACCEPTED : Sprint::OUTCOME_RETURNED,
                ]);
            }

            $sprint->update([
                'status' => SprintStatus::DONE,
                'closed_by' => $request->user()->id,
                'closed_at' => now(),
            ]);
        });

        return response()->json(['data' => $this->detail($request, $project, $sprint)]);
    }

    public function cancel(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update(['status' => SprintStatus::CANCELLED]);

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
