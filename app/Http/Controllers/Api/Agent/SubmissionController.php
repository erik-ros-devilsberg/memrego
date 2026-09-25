<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\UpdateSubmissionRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;

/**
 * The agent-facing submissions surface. Authorization is the token owner's own —
 * the same policies the human surface uses, judged by the owner's LIVE project
 * role. Two powers deliberately exceed the capture-only human surface: `update`
 * can triage (change status) and `destroy` hard-deletes — but each is still
 * bounded by the owner's role. Reads follow the human scoping (the product owner
 * sees the whole queue, everyone else only what they filed) and payloads are lean.
 */
class SubmissionController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $user = $request->user();
        // Eager-load the covering story so a queue of N submissions still costs
        // one user_stories query.
        $query = $project->submissions()->with('userStory')->latest();

        // Mirror the human surface: only the product owner (or admin) sees the
        // whole queue; any other role sees only its own submissions — an agent
        // never sees more of the queue than its owner would.
        if (! $this->canSeeAll($user, $project)) {
            $query->where('user_id', $user->id);
        }

        return response()->json([
            'data' => $query->get()->map(fn (Submission $s) => $this->present($s)),
        ]);
    }

    public function show(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        // A submission the owner may not see is hidden entirely (404), matching
        // the human surface's don't-leak-existence stance.
        if (! $request->user()->can('view', $submission)) {
            abort(404);
        }

        return response()->json(['data' => $this->present($submission)]);
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Submission::class, $project]);

        $submission = $project->submissions()->create($request->validated() + [
            // The token's owning human is recorded as the submitter.
            'user_id' => $request->user()->id,
            'status' => SubmissionStatus::NEW,
        ]);

        return response()->json(['data' => $this->present($submission)], 201);
    }

    public function update(UpdateSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $fields = $request->validated();

        // Two abilities, because the covering story outlives the rest of the
        // record: `update` freezes a submission once it is triaged, but the link
        // must stay correctable, so it is gated by its own product-owner ability.
        if (array_key_exists('user_story_id', $fields)) {
            $this->authorize('link', $submission);
        }

        // Everything else — including the `status` change the human surface never
        // exposes — still obeys the ordinary update rule.
        if (Arr::except($fields, 'user_story_id') !== []) {
            $this->authorize('update', $submission);
        }

        $submission->update($fields);

        return response()->json(['data' => $this->present($submission->fresh())]);
    }

    public function destroy(Request $request, Project $project, Submission $submission): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $submission);

        // Hard delete — the agent surface can purge the intake queue.
        $submission->delete();

        return response()->noContent();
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

    /**
     * Whether the owner sees every submission on the project (product owner /
     * admin) as opposed to only their own.
     */
    private function canSeeAll(User $user, Project $project): bool
    {
        if ($user->is_admin) {
            return true;
        }

        $role = $project->users()->where('users.id', $user->id)->value('project_user.role');

        return $role === 'product-owner';
    }

    /**
     * Serialise a submission with its covering story as a lean nested block, so a
     * client can render and route to the story without a second call. array_merge
     * (not `+`) so the block replaces the full relation `toArray()` would emit.
     * No `can` block — the agent payload stays lean.
     *
     * @return array<string, mixed>
     */
    private function present(Submission $submission): array
    {
        $story = $submission->loadMissing('userStory')->userStory;

        return array_merge($submission->toArray(), [
            'user_story' => $story === null ? null : [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
            ],
        ]);
    }
}
