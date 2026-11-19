<?php

namespace App\Http\Controllers\Api\Agent;

use App\Actions\Stories\ArchiveStory;
use App\Actions\Stories\MoveStory;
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
use Illuminate\Support\Facades\DB;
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
        return response()->json([
            'data' => $project->stories()->filtered($request->only(['status', 'q']))->orderBy('slug')->get(),
        ]);
    }

    public function show(Request $request, Project $project, UserStory $story): JsonResponse
    {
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
        $this->authorize('create', [UserStory::class, $project]);

        $status = UserStoryStatus::tryFrom((string) $request->input('status'));
        if ($status === UserStoryStatus::READY || $status === UserStoryStatus::IN_SPRINT) {
            throw ValidationException::withMessages([
                'status' => "A new story cannot start as {$status->value}: a product owner marks it ready in the dashboard.",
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

    public function update(UpdateUserStoryRequest $request, Project $project, UserStory $story, MoveStory $move): JsonResponse
    {
        $this->authorize('update', $story);

        // The moves themselves are MoveStory's, as on the human surface; the
        // agent may in addition not give or skip `ready`.
        $target = $request->targetStatus();
        if ($target !== null) {
            $move->refuseIllegal($story, $target, $request->boolean('reopen'));
            $this->refuseUnlessMarkedReady($story, $target);
        }

        DB::transaction(function () use ($request, $project, $story, $move, $target) {
            $story->setRelation('project', $project)->update($request->safe()->except(['status', 'reopen']));
            $workPackages = $story->wasChanged('title') ? $story->touchWorkPackages() : null;
            $move->handle($story, $target, $request->boolean('reopen'), $workPackages ?? []);
        });

        return response()->json(['data' => $story->freshOrFail()]);
    }

    /**
     * Ready is the product owner's word, given in the dashboard: an agent acts as
     * its human, but cannot give it, and starts work only from a story that has it.
     */
    private function refuseUnlessMarkedReady(UserStory $story, UserStoryStatus $target): void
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
                'status' => "This story is {$story->status->value}, not ready: a product owner marks it ready in the dashboard.",
            ]);
        }
    }

    public function destroy(Request $request, Project $project, UserStory $story, ArchiveStory $archive): JsonResponse
    {
        $this->authorize('delete', $story);

        // Mirror the human surface: destroy is a soft archive, not a hard delete.
        $archive->handle($story->setRelation('project', $project));

        return response()->json(['data' => $story->freshOrFail()]);
    }
}
