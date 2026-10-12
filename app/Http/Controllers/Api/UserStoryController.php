<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\PlanUserStoryRequest;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Http\Resources\UserStoryResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserStoryController extends Controller
{
    use PagesOnRequest;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        // Batch the vote/comment aggregates + the viewer's own vote so the list carries
        // up/down counts, `comment_count` and `my_vote` without an N+1.
        $query = $project->stories()
            ->withEngagementFor($request->user()->id)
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
                'can_create' => $request->user()->can('create', [UserStory::class, $project]),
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
            'created_by' => $request->user()->id,
        ]);

        return $this->respondWith($request, $story, 201);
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

        return $this->respondWith($request, $story->fresh());
    }

    /**
     * The product owner accepts a story in a sprint: it becomes done and its
     * requests follow (through the model's updated hook).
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

        return $this->respondWith($request, $story->fresh());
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

        DB::transaction(function () use ($story, $target) {
            $open = $story->sprints()->whereIn('status', SprintStatus::open())->pluck('sprints.id');
            $story->sprints()->detach($open->reject(fn ($id) => $id === $target?->id));

            if ($target === null) {
                $story->update(['status' => UserStoryStatus::BACKLOG]);

                return;
            }

            $story->sprints()->syncWithoutDetaching([$target->id]);
            $story->update(['status' => $target->status === SprintStatus::PROPOSED
                ? UserStoryStatus::SHAPING
                : UserStoryStatus::IN_SPRINT]);
        });

        return $this->respondWith($request, $story->fresh());
    }

    public function destroy(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $story);

        $story->update(['status' => UserStoryStatus::ARCHIVED]);

        return $this->respondWith($request, $story->fresh());
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching ProjectController.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }

    /**
     * Hydrate the story's vote data for the viewer and wrap it in the shared
     * resource, so a single story response matches the index shape exactly.
     */
    private function respondWith(Request $request, UserStory $story, int $status = 200): JsonResponse
    {
        $story->loadEngagementFor($request->user()->id);

        return response()->json([
            'data' => (new UserStoryResource($story))->resolve($request) + $this->details($request, $story),
        ], $status);
    }

    /**
     * What the story page shows beyond the list row: who wrote it, the sprint
     * it is planned in (an open one over the closed history), and the requests
     * it answers that the viewer may see (a product owner all, others their own).
     *
     * @return array<string, mixed>
     */
    private function details(Request $request, UserStory $story): array
    {
        $user = $request->user();
        $sprint = $story->sprints()
            ->orderByRaw('status in ('.implode(',', array_fill(0, count(SprintStatus::open()), '?')).') desc', SprintStatus::open())
            ->latest('sprints.id')
            ->first(['sprints.slug', 'sprints.name', 'sprints.status']);
        $seesAll = $user->is_admin || $user->roleOn($story->project) === 'product-owner';

        return [
            'created_by_name' => $story->creator?->name,
            // A stakeholder sees no sprint (SprintPolicy::viewSprints).
            'sprint' => $sprint === null || ! $user->can('viewSprints', [Sprint::class, $story->project]) ? null : $sprint->only(['slug', 'name', 'status']),
            'requests' => $story->submissions()
                ->when(! $seesAll, fn ($query) => $query->where('user_id', $user->id))
                ->latest()
                ->get(['id', 'title', 'type', 'status']),
        ];
    }
}
