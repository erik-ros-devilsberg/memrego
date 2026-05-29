<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Models\Project;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserStoryController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $stories = $project->stories()->orderBy('slug')->get();

        return response()->json([
            'data' => $stories->map(fn (UserStory $story) => $this->present($request, $story)),
            'meta' => [
                // Drives the "New story" button in the SPA without it having to guess.
                'can_create' => $request->user()->can('create', [UserStory::class, $project]),
            ],
        ]);
    }

    public function show(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $this->present($request, $story)]);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [UserStory::class, $project]);

        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->present($request, $story)], 201);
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

        return response()->json(['data' => $this->present($request, $story->fresh())]);
    }

    public function destroy(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $story);

        $story->update(['status' => UserStoryStatus::ARCHIVED]);

        return response()->json(['data' => $this->present($request, $story->fresh())]);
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
     * Serialise a story with a `can` block so the SPA can render read-only vs
     * editable views from the policy rather than re-deriving permissions.
     *
     * @return array<string, mixed>
     */
    private function present(Request $request, UserStory $story): array
    {
        $user = $request->user();

        return $story->toArray() + [
            'can' => [
                'update' => $user->can('update', $story),
                'delete' => $user->can('delete', $story),
            ],
        ];
    }
}
