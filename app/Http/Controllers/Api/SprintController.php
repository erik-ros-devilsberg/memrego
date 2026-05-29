<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SprintController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $sprints = $project->sprints()
            ->with('shapedBy:id,name')
            ->withCount('stories')
            ->orderBy('slug')
            ->get()
            // The list needs the shaper's name and a story count; expose them as
            // flat fields so the SPA doesn't carry a nested user object around.
            ->map(fn (Sprint $sprint) => $sprint->toArray() + [
                'shaped_by_name' => $sprint->shapedBy?->name,
            ]);

        return response()->json(['data' => $sprints]);
    }

    public function show(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $sprint->load('stories')]);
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

    public function approve(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('approve', $sprint);

        $sprint->update([
            'status' => SprintStatus::APPROVED,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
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

    /**
     * Link the sprint to the given story slugs, scoped to the project so a slug
     * from another project can't be attached. Null leaves the links untouched.
     *
     * @param  array<int, string>|null  $slugs
     */
    private function syncStories(Sprint $sprint, Project $project, ?array $slugs): void
    {
        if ($slugs === null) {
            return;
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id');
        $sprint->stories()->sync($ids);
    }

    /**
     * Push the sprint's status down to its linked stories. This is a system
     * action, so it sets the story status directly — no per-story transition
     * checks. Statuses without a mapping (proposed, in_progress) leave stories
     * as they are.
     */
    private function cascadeStoryStatuses(Sprint $sprint): void
    {
        $map = [
            SprintStatus::APPROVED => UserStoryStatus::IN_SPRINT,
            SprintStatus::DONE => UserStoryStatus::DONE,
            SprintStatus::CANCELLED => UserStoryStatus::BACKLOG,
        ];

        $target = $map[$sprint->status] ?? null;
        if ($target === null) {
            return;
        }

        UserStory::whereIn('id', $sprint->stories()->pluck('user_stories.id'))
            ->update(['status' => $target]);
    }
}
