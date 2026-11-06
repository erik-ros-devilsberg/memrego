<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveSprintRequest;
use App\Http\Requests\CloseSprintRequest;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Http\Resources\SprintResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SprintController extends Controller
{
    use PresentsStories, SyncsSprintStories;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        $sprints = $project->sprints()
            ->withRow()
            ->orderBy('slug')
            ->get()
            // Hand every row the already-bound project so the `can` checks don't
            // lazy-load it once per sprint.
            ->each(fn (Sprint $sprint) => $sprint->setRelation('project', $project));

        return response()->json([
            'data' => SprintResource::collection($sprints)->resolve($request),
            'meta' => ['can_create' => $this->actor($request)->can('create', [Sprint::class, $project])],
        ]);
    }

    public function show(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return $this->respondWith($request, $project, $sprint);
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

        // Fresh, so the DB default (status `proposed`) is reflected in the response.
        return $this->respondWith($request, $project, $sprint->freshOrFail(), status: 201);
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

        // The stories it took out are answered too, with their new status and sprint.
        return $this->respondWith($request, $project, $sprint, $linked->modelKeys());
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
            'approved_by' => $this->actor($request)->id,
            'approved_at' => now(),
        ]);

        $moved = $this->moveStoriesTo($sprint, UserStoryStatus::IN_SPRINT);
        ProjectChanged::send($project, $sprint, $moved, Submission::followStories($moved->modelKeys()));

        return $this->respondWith($request, $project, $sprint);
    }

    /**
     * The product owner closes the sprint. No choices: a story already accepted
     * is recorded as `accepted`, every other story goes back to the backlog and
     * is recorded as `returned`, and work packages stay as they are. The
     * closed sprint keeps its story links as history.
     */
    public function close(CloseSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        DB::transaction(function () use ($request, $project, $sprint) {
            $sprint->update([
                'status' => SprintStatus::DONE,
                'closed_by' => $this->actor($request)->id,
                'closed_at' => now(),
            ]);

            $returned = [];
            foreach ($sprint->stories as $story) {
                $accepted = $story->status === UserStoryStatus::DONE;

                if (! $accepted) {
                    $story->update(['status' => UserStoryStatus::BACKLOG]);
                    $returned[] = $story;
                }

                $sprint->stories()->updateExistingPivot($story->id, [
                    'outcome' => $accepted ? Sprint::OUTCOME_ACCEPTED : Sprint::OUTCOME_RETURNED,
                ]);
            }

            $requests = Submission::followStories(array_map(fn ($story) => $story->id, $returned));
            ProjectChanged::send($project, $sprint, $returned, $requests);
        });

        return $this->respondWith($request, $project, $sprint);
    }

    public function cancel(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update(['status' => SprintStatus::CANCELLED]);

        $moved = $this->cascadeStoryStatuses($sprint);
        ProjectChanged::send($project, $sprint, $moved, Submission::followStories($moved->modelKeys()));

        return $this->respondWith($request, $project, $sprint);
    }

    /**
     * The sprint row plus its stories, and any others it changed ($removed), complete
     * with their requests: every sprint response but the index has this shape,
     * so the SPA applies the row to its sprints store, the stories to its
     * stories store and the requests to its requests store.
     *
     * @param  array<int, int>  $removed
     */
    private function respondWith(Request $request, Project $project, Sprint $sprint, array $removed = [], int $status = 200): JsonResponse
    {
        $sprint->setRelation('project', $project)->loadRow();

        return response()->json([
            'data' => (new SprintResource($sprint))->resolve($request),
            ...$this->storiesWithRequests($request, $project, [...$sprint->stories->modelKeys(), ...$removed]),
        ], $status);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
