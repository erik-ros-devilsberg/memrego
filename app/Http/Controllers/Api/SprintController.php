<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SprintController extends Controller
{
    use SyncsSprintStories;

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

    /**
     * Human sign-off: accept a finished sprint. Records who and when, like
     * approve, and moves the sprint's stories to done.
     */
    public function signOff(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('signOff', $sprint);

        $sprint->update([
            'status' => SprintStatus::DONE,
            'signed_off_by' => $request->user()->id,
            'signed_off_at' => now(),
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
}
