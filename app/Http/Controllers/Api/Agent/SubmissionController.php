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
use App\Http\Requests\StoreSubmissionImageRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionComment;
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

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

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
        $this->guardProjectVisible($request, $project);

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
        $this->guardProjectVisible($request, $project);
        if (! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }

        return response()->json([
            'data' => $submission->comments()->with('author:id,name')->latest()->orderByDesc('id')->get()
                ->map(fn (SubmissionComment $comment) => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
                    'created_at' => $comment->created_at,
                    'edited' => $comment->isEdited(),
                ])->values(),
        ]);
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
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
        $this->guardProjectVisible($request, $project);

        $this->authorize('update', $submission);

        $submission->update($request->validated());
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function attachStory(AttachSubmissionStoryRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->promoteWithStory($submission, $request->integer('user_story_id'));

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function detachStory(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->demoteWithoutStory($submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function decline(DeclineSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::DECLINED, $request->validated('reason'));

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    public function reopen(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::NEW);

        return response()->json(['data' => $this->present($submission->freshOrFail())]);
    }

    /**
     * Done by hand, with or without a story; reopen takes it back to new.
     */
    public function done(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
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
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $submission);

        $this->addImage($request, $submission);

        return response()->json(['data' => $this->present($submission->freshOrFail())], 201);
    }

    public function showImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): StreamedResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('view', $submission);

        return $this->serveImage($image);
    }

    public function destroyImage(Request $request, Project $project, Submission $submission, SubmissionImage $image): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $submission);

        $this->removeImage($submission, $image);

        return response()->noContent();
    }

    public function destroy(Request $request, Project $project, Submission $submission): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('delete', $submission);

        // Hard delete — the agent surface can purge the intake queue.
        $submission->delete();
        ProjectChanged::send($project, $submission);

        return response()->noContent();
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
        if (! array_key_exists('comment_count', $submission->getAttributes())) {
            $submission->loadCount('comments as comment_count');
        }

        return array_merge(collect($submission->toArray())->except('images')->all(), [
            // Each through its agent endpoint: fetch it with the token.
            'images' => $this->presentImages($submission, 'api.agent.projects.submissions.images.show'),
            'user_story' => $story === null ? null : [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
            ],
        ]);
    }
}
