<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesSubmissionImages;
use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Concerns\PresentsRequests;
use App\Http\Controllers\Concerns\TriagesSubmissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSubmissionStoryRequest;
use App\Http\Requests\DeclineSubmissionRequest;
use App\Http\Requests\PageRequest;
use App\Http\Requests\StoreSubmissionImageRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Http\Resources\Agent\CommentResource;
use App\Http\Resources\SubmissionResource;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\SubmissionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The agent-facing submissions surface. Authorization is the token owner's own —
 * the same policies the human surface uses, judged by the owner's LIVE project
 * role. Content edits and triage match the human surface exactly; one power
 * deliberately exceeds it: `destroy` hard-deletes, bounded by the owner's role.
 * Reads follow the human scoping (the product owner sees the whole queue,
 * everyone else only what they filed) and payloads are lean.
 */
class SubmissionController extends Controller
{
    use ManagesSubmissionImages, PagesOnRequest, PresentsRequests, TriagesSubmissions;

    public function index(PageRequest $request, Project $project): JsonResponse
    {
        // Mirror the human surface: every member's agent sees the whole queue.
        // Eager-load the covering story, the images and the comment count so a
        // queue of N submissions still costs one query each.
        $query = $project->submissions()->with(['userStory', 'images'])->withCount('comments as comment_count')->latest();

        $query->filtered($request->only(['status', 'type', 'q']));

        [$submissions, $paging] = $this->pageOnRequest($query, $request);

        return response()->json([
            'data' => $submissions->map(fn (Submission $s) => $this->present($s)),
            ...($paging ? ['meta' => $paging] : []),
        ]);
    }

    public function show(Request $request, Project $project, Submission $submission): JsonResponse
    {
        // A submission the owner may not see is hidden entirely (404), matching
        // the human surface's don't-leak-existence stance.
        if (! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }

        return response()->json(['data' => $this->present($submission)]);
    }

    /**
     * The request's comments, newest first: how the product owner talks to the
     * agents. Read only; agents never write one.
     */
    public function comments(Request $request, Project $project, Submission $submission): JsonResponse
    {
        if (! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }

        return CommentResource::collection(
            $submission->comments()->with('author:id,name')->latest()->orderByDesc('id')->get()
        )->response();
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $this->authorize('create', [Submission::class, $project]);

        $submission = $project->submissions()->create($request->validated() + [
            // The token's owning human is recorded as the submitter.
            'user_id' => $this->actor($request)->id,
            'status' => SubmissionStatus::NEW,
        ]);
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->present($submission)], 201);
    }

    public function update(UpdateSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('update', $submission);

        $submission->update($request->validated());
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function attachStory(AttachSubmissionStoryRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('triage', $submission);

        $this->promoteWithStory($submission, $request->integer('user_story_id'));

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function detachStory(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('triage', $submission);

        $this->demoteWithoutStory($submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function decline(DeclineSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::DECLINED, $request->validated('reason'));

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function reopen(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::NEW);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    /**
     * Done by hand, with or without a story; reopen takes it back to new.
     */
    public function done(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::DONE);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    /**
     * Add an image to the request (whoever may edit it). Returns the fresh
     * request, images included.
     */
    public function storeImage(StoreSubmissionImageRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->authorize('update', $submission);

        $this->addImage($request, $submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())], 201);
    }

    public function showImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): StreamedResponse
    {
        $this->authorize('view', $submission);

        return $this->serveImage($image);
    }

    public function destroyImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): Response
    {
        $this->authorize('update', $submission);

        $this->removeImage($submission, $image);

        return response()->noContent();
    }

    public function destroy(Request $request, Project $project, Submission $submission): Response
    {
        $this->authorize('delete', $submission);

        // Hard delete — the agent surface can purge the intake queue.
        $submission->delete();
        ProjectChanged::send($project, $submission);

        return response()->noContent();
    }

    /**
     * The agent's request row (SubmissionResource): no `can` block, the
     * agent payload stays lean.
     *
     * @return array<string, mixed>
     */
    private function present(Submission $submission): array
    {
        return (new SubmissionResource($submission))->resolve();
    }
}
