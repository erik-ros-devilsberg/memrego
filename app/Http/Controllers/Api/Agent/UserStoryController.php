<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The agent-facing user-stories surface. Authorization is the token owner's own:
 * every request is judged by the owner's LIVE project role via the same policies
 * the human surface uses (the token only proves which human is acting). Reads are
 * blanket project-wide once the owner may view the project, and payloads are lean
 * (no dashboard `can` blocks).
 */
class UserStoryController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => $project->stories()->filtered($request->only(['status', 'q']))->orderBy('slug')->get(),
        ]);
    }

    public function show(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $story]);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [UserStory::class, $project]);

        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            // The token's owning human is recorded as the author.
            'created_by' => $request->user()->id,
        ]);
        ProjectChanged::send($project, $story);

        return response()->json(['data' => $story], 201);
    }

    public function update(UpdateUserStoryRequest $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $story);

        // Same transition rules the human surface enforces — the status field is
        // a guarded set, not free movement.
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

        return response()->json(['data' => $story->fresh()]);
    }

    public function destroy(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $story);

        // Mirror the human surface: destroy is a soft archive, not a hard delete.
        $story->update(['status' => UserStoryStatus::ARCHIVED]);
        ProjectChanged::send($project, $story, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return response()->json(['data' => $story->fresh()]);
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
