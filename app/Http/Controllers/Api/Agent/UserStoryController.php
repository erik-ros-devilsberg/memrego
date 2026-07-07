<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Models\Project;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * The agent-facing user-stories surface. Unlike the human controller this does
 * NOT run project-membership policies — the `ability:` middleware on the route
 * already proved the token may act on this project's stories. Reads are blanket
 * project-wide and payloads are lean (no dashboard `can` blocks).
 */
class UserStoryController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        return response()->json([
            'data' => $project->stories()->orderBy('slug')->get(),
        ]);
    }

    public function show(Project $project, UserStory $story): JsonResponse
    {
        return response()->json(['data' => $story]);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            // The token's owning human is recorded as the author.
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $story], 201);
    }

    public function update(UpdateUserStoryRequest $request, Project $project, UserStory $story): JsonResponse
    {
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

        return response()->json(['data' => $story->fresh()]);
    }

    public function destroy(Project $project, UserStory $story): JsonResponse
    {
        // Mirror the human surface: destroy is a soft archive, not a hard delete.
        $story->update(['status' => UserStoryStatus::ARCHIVED]);

        return response()->json(['data' => $story->fresh()]);
    }
}
