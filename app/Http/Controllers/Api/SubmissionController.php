<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\TriagesSubmissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSubmissionStoryRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubmissionController extends Controller
{
    use TriagesSubmissions;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $user = $request->user();
        // Eager-load the covering story so a queue of N submissions still costs
        // one user_stories query.
        $query = $project->submissions()->with('userStory')->latest();

        // The product owner (and admin) sees the whole queue; everyone else only
        // the submissions they filed.
        if (! $this->canSeeAll($user, $project)) {
            $query->where('user_id', $user->id);
        }

        // Optional filters, both ignored when the param is absent.
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        // Hand every row the already-bound project so the per-row `can` check
        // doesn't lazy-load it.
        $submissions = $query->get()
            ->each(fn (Submission $submission) => $submission->setRelation('project', $project));

        return response()->json([
            'data' => $submissions->map(fn (Submission $s) => $this->present($request, $s)),
            'meta' => [
                'can_create' => $user->can('create', [Submission::class, $project]),
            ],
        ]);
    }

    public function show(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        // A submission the caller may not see is hidden entirely (404), matching
        // the don't-leak-existence stance used for projects and stories.
        if (! $request->user()->can('view', $submission)) {
            abort(404);
        }

        return response()->json(['data' => $this->present($request, $submission)]);
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Submission::class, $project]);

        $submission = $project->submissions()->create($request->validated() + [
            'user_id' => $request->user()->id,
            'status' => SubmissionStatus::NEW,
        ]);

        return response()->json(['data' => $this->present($request, $submission)], 201);
    }

    public function update(UpdateSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $this->authorize('update', $submission);

        $submission->update($request->validated());

        return response()->json(['data' => $this->present($request, $submission->fresh())]);
    }

    public function attachStory(AttachSubmissionStoryRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->promoteWithStory($submission, $request->integer('user_story_id'));

        return response()->json(['data' => $this->present($request, $submission->fresh())]);
    }

    public function detachStory(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->demoteWithoutStory($submission);

        return response()->json(['data' => $this->present($request, $submission->fresh())]);
    }

    public function decline(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setUnlinkedStatus($submission, SubmissionStatus::DECLINED);

        return response()->json(['data' => $this->present($request, $submission->fresh())]);
    }

    public function reopen(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setUnlinkedStatus($submission, SubmissionStatus::NEW);

        return response()->json(['data' => $this->present($request, $submission->fresh())]);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }

    /**
     * Whether the user sees every submission on the project (product owner) as
     * opposed to only their own.
     */
    private function canSeeAll($user, Project $project): bool
    {
        if ($user->is_admin) {
            return true;
        }

        return $user->roleOn($project) === 'product-owner';
    }

    /**
     * Serialise a submission with a `can` block so the SPA can render read-only
     * vs editable views from the policy rather than re-deriving permissions, plus
     * the covering story as a lean nested block so the SPA can link straight to
     * it. array_merge (not `+`) so that block replaces the full relation
     * `toArray()` would otherwise emit.
     *
     * @return array<string, mixed>
     */
    private function present(Request $request, Submission $submission): array
    {
        $story = $submission->loadMissing('userStory')->userStory;

        return array_merge($submission->toArray(), [
            'user_story' => $story === null ? null : [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
            ],
            'can' => [
                'update' => $request->user()->can('update', $submission),
                'triage' => $request->user()->can('triage', $submission),
            ],
        ]);
    }
}
