<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesSubmissionImages;
use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Concerns\TriagesSubmissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSubmissionStoryRequest;
use App\Http\Requests\DeclineSubmissionRequest;
use App\Http\Requests\DestroySubmissionsRequest;
use App\Http\Requests\StoreSubmissionImageRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\SubmissionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionController extends Controller
{
    use ManagesSubmissionImages, PagesOnRequest, TriagesSubmissions;

    /**
     * Delete several requests of the project at once (POST, ids in the body).
     * All must belong to the project; a foreign id refuses the whole batch.
     */
    public function destroyMany(DestroySubmissionsRequest $request, Project $project): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('deleteMany', [Submission::class, $project]);

        // One by one, so each deletion is pushed live (a mass delete skips model events).
        $project->submissions()->whereIn('id', $request->validated('ids'))->get()->each->delete();

        return response()->noContent();
    }

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $user = $request->user();
        // Every member sees the whole queue. Eager-load the covering story, the
        // filer and the images so a queue of N submissions still costs one query each.
        $query = $project->submissions()->with(['userStory', 'submitter:id,name', 'images'])->latest();

        $query->filtered($request->only(['status', 'type', 'q']));

        // Hand every row the already-bound project so the per-row `can` check
        // doesn't lazy-load it.
        [$submissions, $paging] = $this->pageOnRequest($query, $request);
        $submissions->each(fn (Submission $submission) => $submission->setRelation('project', $project));

        return response()->json([
            'data' => $submissions->map(fn (Submission $s) => $this->present($request, $s)),
            'meta' => [
                'can_create' => $user->can('create', [Submission::class, $project]),
                'can_delete' => $user->can('deleteMany', [Submission::class, $project]),
                ...$paging,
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

    /**
     * Add an image to the request (whoever may edit it). Returns the fresh
     * request, images included.
     */
    public function storeImage(StoreSubmissionImageRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $submission);

        $this->addImage($request, $submission);

        return response()->json(['data' => $this->present($request, $submission->fresh())], 201);
    }

    public function showImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): StreamedResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('view', $submission);

        return $this->serveImage($image);
    }

    /**
     * Remove an image from the request. Returns the fresh request, like adding one.
     */
    public function destroyImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $submission);

        $this->removeImage($submission, $image);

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

    public function decline(DeclineSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setUnlinkedStatus($submission, SubmissionStatus::DECLINED, $request->validated('reason'));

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
        $filer = $submission->loadMissing('submitter:id,name')->submitter;

        return array_merge(collect($submission->toArray())->except(['submitter', 'images'])->all(), [
            // Each through its endpoint, gated by the request's `view`.
            'images' => $this->presentImages($submission, 'api.projects.submissions.images.show'),
            // Who filed it: name only, never the email.
            'filed_by' => $filer === null ? null : ['id' => $filer->id, 'name' => $filer->name],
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
