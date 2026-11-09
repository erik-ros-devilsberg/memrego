<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserStoryRequest;
use App\Http\Requests\UpdateUserStoryRequest;
use App\Models\Project;
use App\Models\Sprint;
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

        // The sprint and the requests come as one-line references: the agent reads
        // a story often, so the response must not grow with the item bodies. The
        // sprint is the one the dashboard row shows (open over closed, latest
        // first), hidden from a stakeholder as on the human surface.
        $sprint = $this->actor($request)->can('viewSprints', [Sprint::class, $project])
            ? $story->load(['sprints' => fn ($q) => $q->select('sprints.id', 'sprints.slug', 'sprints.status')])->shownSprint()
            : null;

        return response()->json(['data' => $story->attributesToArray() + [
            'comment_count' => $story->comments()->count(),
            'sprint' => $sprint?->only(['slug', 'status']),
            'submissions' => $story->submissions()->orderBy('id')->get(['id', 'type', 'title', 'status'])
                ->map(fn (Submission $submission) => $submission->only(['id', 'type', 'title', 'status']))->values()->all(),
        ]]);
    }

    public function store(StoreUserStoryRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [UserStory::class, $project]);

        $status = $request->input('status');
        if ($status === UserStoryStatus::READY || $status === UserStoryStatus::IN_SPRINT) {
            throw ValidationException::withMessages([
                'status' => "A new story cannot start as {$status}: a product owner marks it ready in the dashboard.",
            ]);
        }

        $story = $project->stories()->create($request->validated() + [
            'status' => $request->input('status', UserStoryStatus::BACKLOG),
            // The token's owning human is recorded as the author.
            'created_by' => $this->actor($request)->id,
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
            $this->refuseUnlessMarkedReady($story, $target);
        }

        $story->update($request->safe()->except('reopen'));
        $workPackages = $story->wasChanged('title') ? $story->touchWorkPackages() : null;
        ProjectChanged::send($project, $story, $workPackages ?? [], Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return response()->json(['data' => $story->freshOrFail()]);
    }

    /**
     * Ready is the product owner's word, given in the dashboard: an agent acts as
     * its human, but cannot give it, and starts work only from a story that has it.
     */
    private function refuseUnlessMarkedReady(UserStory $story, string $target): void
    {
        if ($target === $story->status) {
            return;
        }
        if ($target === UserStoryStatus::READY) {
            throw ValidationException::withMessages([
                'status' => 'Only a product owner marks a story ready, in the dashboard.',
            ]);
        }
        if ($target === UserStoryStatus::IN_SPRINT && $story->status !== UserStoryStatus::READY) {
            throw ValidationException::withMessages([
                'status' => "This story is {$story->status}, not ready: a product owner marks it ready in the dashboard.",
            ]);
        }
    }

    public function destroy(Request $request, Project $project, UserStory $story): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $story);

        // Mirror the human surface: destroy is a soft archive, not a hard delete.
        $story->update(['status' => UserStoryStatus::ARCHIVED]);
        ProjectChanged::send($project, $story, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));

        return response()->json(['data' => $story->freshOrFail()]);
    }

    /**
     * A project the token owner cannot view returns 404 (don't leak existence),
     * matching the human surface's read-scoping convention.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
