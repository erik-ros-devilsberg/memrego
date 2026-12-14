<?php

namespace App\Http\Controllers\Api;

use App\Actions\Sprints\ApproveSprint;
use App\Actions\Sprints\CancelSprint;
use App\Actions\Sprints\CloseSprint;
use App\Actions\Sprints\MoveSprint;
use App\Actions\Sprints\UnapproveSprint;
use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveSprintRequest;
use App\Http\Requests\CancelSprintRequest;
use App\Http\Requests\CloseSprintRequest;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UnapproveSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Http\Resources\SprintResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SprintController extends Controller
{
    use PresentsStories, SyncsSprintStories;

    public function index(Request $request, Project $project): JsonResponse
    {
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
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return $this->respondWith($request, $project, $sprint);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $this->authorize('create', [Sprint::class, $project]);
        $this->refuseMoves($project, null, $request->input('stories'), $request->boolean('move'));

        $sprint = $project->sprints()->create(
            // A sent status (validated) wins; otherwise proposed, as the DB default.
            $request->safe()->except('stories') + ['shaped_by' => $this->actor($request)->id, 'status' => SprintStatus::PROPOSED],
        );

        $linked = $this->syncStories($sprint, $project, $request->input('stories'));
        ProjectChanged::send($project, $sprint, $linked);

        // Fresh, so the DB default (status `proposed`) is reflected in the response.
        return $this->respondWith($request, $project, $sprint->freshOrFail(), status: 201);
    }

    /**
     * The fields and stories are written here; a status move goes to its
     * action (MoveSprint), which refuses an illegal one. One transaction, so a
     * refused move writes nothing.
     */
    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint, MoveSprint $move): JsonResponse
    {
        $this->authorize('update', $sprint);
        $to = $request->targetStatus();
        if ($to === SprintStatus::CANCELLED && $sprint->status !== $to) {
            $this->authorize('cancel', $sprint);
        }
        $this->refuseMoves($project, $sprint, $request->input('stories'), $request->boolean('move'));

        $held = $sprint->stories()->pluck('id')->all();
        $linked = DB::transaction(function () use ($request, $project, $sprint, $move, $to) {
            $sprint->update($request->safe()->except(['stories', 'status']));
            $linked = $this->syncStories($sprint, $project, $request->input('stories'));
            $move->handle($sprint, $to, $linked);

            return $linked;
        });

        // The stories it took out (or cancelling sent back) are answered too,
        // with their new status and sprint.
        return $this->respondWith($request, $project, $sprint, [...$held, ...$linked->whereInstanceOf(UserStory::class)->modelKeys()]);
    }

    public function approve(ApproveSprintRequest $request, Project $project, Sprint $sprint, ApproveSprint $approve): JsonResponse
    {
        $approve->handle($sprint->setRelation('project', $project), $this->actor($request));

        return $this->respondWith($request, $project, $sprint);
    }

    /** A sprint approved by mistake is proposed again; the stories it moved back are answered too. */
    public function unapprove(UnapproveSprintRequest $request, Project $project, Sprint $sprint, UnapproveSprint $unapprove): JsonResponse
    {
        $unapprove->handle($sprint->setRelation('project', $project));

        return $this->respondWith($request, $project, $sprint);
    }

    public function close(CloseSprintRequest $request, Project $project, Sprint $sprint, CloseSprint $close): JsonResponse
    {
        // The stories it sent back have left the sprint; they are answered too.
        $held = $sprint->stories()->pluck('id')->all();
        $close->handle($sprint->setRelation('project', $project), $this->actor($request));

        return $this->respondWith($request, $project, $sprint, $held);
    }

    public function cancel(CancelSprintRequest $request, Project $project, Sprint $sprint, CancelSprint $cancel): JsonResponse
    {
        $held = $sprint->stories()->pluck('id')->all();
        $cancel->handle($sprint->setRelation('project', $project), $request->choices() ?? []);

        return $this->respondWith($request, $project, $sprint, $held);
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
            ...$this->storiesWithRequests($request, $project, array_values(array_unique([...$sprint->stories->modelKeys(), ...$removed]))),
        ], $status);
    }
}
