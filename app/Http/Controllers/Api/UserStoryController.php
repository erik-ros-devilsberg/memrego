<?php

namespace App\Http\Controllers\Api;

use App\Actions\Stories\AcceptStory;
use App\Actions\Stories\ArchiveStory;
use App\Actions\Stories\GuardSprintMove;
use App\Actions\Stories\MoveStory;
use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptUserStoryRequest;
use App\Http\Requests\PageRequest;
use App\Http\Requests\PlanUserStoryRequest;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Http\Resources\SprintResource;
use App\Http\Resources\UserStoryResource;
use App\Http\Resources\WorkPackageResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserStoryController extends Controller
{
    use PagesOnRequest, PresentsStories;

    public function index(PageRequest $request, Project $project): JsonResponse
    {
        // Batch everything the row needs (engagement, creator, sprints for who
        // sees them) so the list carries it without an N+1.
        $query = $project->stories()
            ->withRowFor($this->actor($request)->can('viewSprints', [Sprint::class, $project]))
            ->filtered($request->only(['status', 'q']))
            ->orderBy('slug');

        // Hand every row the already-bound project so the `can` checks don't
        // lazy-load it once per story.
        [$stories, $paging] = $this->pageOnRequest($query, $request);
        $stories->each(fn (UserStory $story) => $story->setRelation('project', $project));

        return response()->json([
            'data' => UserStoryResource::collection($stories)->resolve($request),
            'meta' => [
                // Drives the "New story" button in the SPA without it having to guess.
                'can_create' => $this->actor($request)->can('create', [UserStory::class, $project]),
                ...$paging,
            ],
        ]);
    }

    public function show(Request $request, Project $project, UserStory $story): JsonResponse
    {
        return $this->respondWith($request, $story);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $this->authorize('create', [UserStory::class, $project]);

        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            'created_by' => $this->actor($request)->id,
        ]);
        ProjectChanged::send($project, $story);

        return $this->respondWith($request, $story->freshOrFail(), 201);
    }

    /**
     * The fields are written here; a status move goes to its action
     * (MoveStory), which refuses an illegal one. One transaction, so a refused
     * move writes nothing.
     */
    public function update(UpdateUserStoryRequest $request, Project $project, UserStory $story, MoveStory $move): JsonResponse
    {
        $this->authorize('update', $story);

        $workPackages = DB::transaction(function () use ($request, $project, $story, $move) {
            $story->setRelation('project', $project)->update($request->safe()->except(['status', 'reopen']));
            $workPackages = $story->wasChanged('title') ? $story->touchWorkPackages() : null;
            $move->handle($story, $request->targetStatus(), $request->boolean('reopen'), $workPackages ?? []);

            return $workPackages;
        });

        return $this->respondWith($request, $story->freshOrFail(), workPackages: $workPackages);
    }

    public function accept(AcceptUserStoryRequest $request, Project $project, UserStory $story, AcceptStory $accept): JsonResponse
    {
        $accept->handle(
            $story->setRelation('project', $project),
            $this->actor($request),
            $request->ticks('criteria'),
            $request->ticks('definition_of_done'),
        );

        return $this->respondWith($request, $story->freshOrFail());
    }

    /**
     * Plan the story: into an open sprint (`sprint`: slug) or back to the
     * backlog (`sprint`: null). The story leaves the sprint it was in, by the
     * rules of GuardSprintMove, and its status follows: shaping in a proposed
     * sprint, in sprint in a started one, backlog without one.
     */
    public function plan(PlanUserStoryRequest $request, Project $project, UserStory $story, GuardSprintMove $guard): JsonResponse
    {
        $this->authorize('update', $story);

        if (in_array($story->status, [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED], true)) {
            throw ValidationException::withMessages([
                'status' => "A {$story->status->value} story cannot be planned; reopen it first.",
            ]);
        }

        $target = $request->validated('sprint') === null
            ? null
            : $project->sprints()->where('slug', $request->validated('sprint'))->firstOrFail();
        if ($target !== null) {
            $guard->handle([$story], $target, $request->boolean('move'), 'sprint');
        }

        // The sprints the story left or joined change too: their stories are
        // part of them.
        $changed = DB::transaction(function () use ($story, $target, $project) {
            $from = $story->sprint_id;
            $story->update([
                'sprint_id' => $target?->id,
                'status' => match (true) {
                    $target === null => UserStoryStatus::BACKLOG,
                    $target->status === SprintStatus::PROPOSED => UserStoryStatus::SHAPING,
                    default => UserStoryStatus::IN_SPRINT,
                },
            ]);
            $changed = $from === $target?->id ? [] : array_filter([$from, $target?->id]);

            return $project->sprints()->whereKey($changed)->orderBy('id')->get()
                ->each(fn (Sprint $sprint) => $sprint->touch());
        });
        ProjectChanged::send($project, $story, $changed, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return $this->respondWith($request, $story->freshOrFail(), sprints: $changed);
    }

    public function destroy(Request $request, Project $project, UserStory $story, ArchiveStory $archive): JsonResponse
    {
        $this->authorize('delete', $story);

        $archive->handle($story->setRelation('project', $project));

        return $this->respondWith($request, $story->freshOrFail());
    }

    /**
     * The story row plus the story's requests, complete: every story response
     * (show and each write) has this shape, so the SPA applies the row to its
     * stories store and the requests to its requests store.
     *
     * @param  Collection<int, Sprint>|null  $sprints
     * @param  Collection<int, WorkPackage>|null  $workPackages
     */
    private function respondWith(Request $request, UserStory $story, int $status = 200, ?Collection $sprints = null, ?Collection $workPackages = null): JsonResponse
    {
        $project = $request->route('project');
        $story->setRelation('project', $project);

        return response()->json([
            'data' => $this->storyRow($request, $story),
            'requests' => $this->storyRequests($request, $story),
            ...($sprints === null ? [] : [
                'sprints' => SprintResource::collection($sprints->each(fn (Sprint $sprint) => $sprint->setRelation('project', $project)->loadRow()))->resolve($request),
            ]),
            ...($workPackages === null ? [] : [
                'work_packages' => WorkPackageResource::collection($workPackages->each(fn (WorkPackage $workPackage) => $workPackage->sprint->setRelation('project', $project)))->resolve($request),
            ]),
        ], $status);
    }
}
