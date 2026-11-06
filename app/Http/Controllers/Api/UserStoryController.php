<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Concerns\PresentsStories;
use App\Http\Controllers\Controller;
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

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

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
        $this->guardProjectVisible($request, $project);

        return $this->respondWith($request, $story);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [UserStory::class, $project]);

        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            'created_by' => $this->actor($request)->id,
        ]);
        ProjectChanged::send($project, $story);

        return $this->respondWith($request, $story->freshOrFail(), 201);
    }

    public function update(UpdateUserStoryRequest $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $story);

        if ($request->filled('status')) {
            $target = $request->input('status');
            $reopen = $request->boolean('reopen');

            if (! UserStoryStatus::canTransition($story->status, $target, $reopen)) {
                throw ValidationException::withMessages([
                    'status' => "Illegal status transition from {$story->status} to {$target}."
                        .($story->status === UserStoryStatus::DONE ? ' Pass reopen=true to reopen a done story.' : ''),
                ]);
            }
        }

        $story->update($request->safe()->except('reopen'));
        $workPackages = $story->wasChanged('title') ? $story->touchWorkPackages() : null;
        ProjectChanged::send($project, $story, $workPackages ?? [], Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return $this->respondWith($request, $story->freshOrFail(), workPackages: $workPackages);
    }

    /**
     * The product owner accepts a story in a sprint: it becomes done and its
     * requests follow.
     */
    public function accept(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('accept', $story);

        if ($story->status !== UserStoryStatus::IN_SPRINT) {
            throw ValidationException::withMessages([
                'status' => "Only a story in a sprint can be accepted; this one is {$story->status}.",
            ]);
        }

        $story->update(['status' => UserStoryStatus::DONE]);
        ProjectChanged::send($project, $story, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return $this->respondWith($request, $story->freshOrFail());
    }

    /**
     * Plan the story: into an open sprint (`sprint`: slug) or back to the
     * backlog (`sprint`: null). The story leaves any other open sprint, closed
     * sprints keep it as history, and its status follows: shaping in a proposed
     * sprint, in sprint in a started one, backlog without one.
     */
    public function plan(PlanUserStoryRequest $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $story);

        if (in_array($story->status, [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED], true)) {
            throw ValidationException::withMessages([
                'status' => "A {$story->status} story cannot be planned; reopen it first.",
            ]);
        }

        $target = $request->validated('sprint') === null
            ? null
            : $project->sprints()->where('slug', $request->validated('sprint'))->firstOrFail();

        // The sprints the story left or joined change too: their stories are
        // part of them.
        $changed = DB::transaction(function () use ($story, $target, $project) {
            $open = $story->sprints()->whereIn('status', SprintStatus::open())->pluck('sprints.id');
            $left = $open->reject(fn ($id) => $id === $target?->id)->values();
            $story->sprints()->detach($left);
            $joined = $target === null ? [] : $story->sprints()->syncWithoutDetaching([$target->id])['attached'];

            $story->update(['status' => match (true) {
                $target === null => UserStoryStatus::BACKLOG,
                $target->status === SprintStatus::PROPOSED => UserStoryStatus::SHAPING,
                default => UserStoryStatus::IN_SPRINT,
            }]);

            return $project->sprints()->whereKey([...$left, ...$joined])->orderBy('id')->get()
                ->each(fn (Sprint $sprint) => $sprint->touch());
        });
        ProjectChanged::send($project, $story, $changed, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return $this->respondWith($request, $story->freshOrFail(), sprints: $changed);
    }

    public function destroy(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $story);

        $story->update(['status' => UserStoryStatus::ARCHIVED]);
        ProjectChanged::send($project, $story, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return $this->respondWith($request, $story->freshOrFail());
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching ProjectController.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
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
