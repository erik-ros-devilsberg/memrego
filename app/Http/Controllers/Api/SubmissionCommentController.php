<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubmissionCommentResource;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Comments on a request, written on the session surface (agents read them on
 * theirs). Any member who sees the request reads and adds comments; a
 * non-member gets a 404. Edit and delete go through SubmissionCommentPolicy.
 * Every write touches the request (its comment count moved) and tells it.
 */
class SubmissionCommentController extends Controller
{
    use PresentsRequests;

    /**
     * Newest first. The bound request (and its project) is attached to each
     * comment so the policy's delete check does not reload them per row.
     */
    public function index(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardVisible($request, $project, $submission);

        $comments = $submission->comments()
            ->with('author')
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->each(fn (SubmissionComment $comment) => $comment->setRelation('submission', $submission));

        return response()->json([
            'data' => SubmissionCommentResource::collection($comments)->resolve($request),
        ]);
    }

    public function store(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardVisible($request, $project, $submission);

        $comment = $submission->comments()->create($this->validated($request) + [
            'user_id' => $this->actor($request)->id,
        ]);
        $submission->touch();
        ProjectChanged::send($project, $submission);

        return $this->respondWith($request, $comment, $project, $submission, 201);
    }

    public function update(Request $request, Project $project, Submission $submission, SubmissionComment $comment): JsonResponse
    {
        $this->guardVisible($request, $project, $submission);
        $this->authorize('update', $comment);

        $comment->update($this->validated($request) + ['edited_at' => now()]);
        $submission->touch();
        ProjectChanged::send($project, $submission);

        return $this->respondWith($request, $comment, $project, $submission);
    }

    /**
     * Returns the request, whose comment count moved, as `request`.
     */
    public function destroy(Request $request, Project $project, Submission $submission, SubmissionComment $comment): JsonResponse
    {
        $this->guardVisible($request, $project, $submission);
        $comment->setRelation('submission', $submission);
        $this->authorize('delete', $comment);

        $comment->delete();
        $submission->touch();
        ProjectChanged::send($project, $submission);

        return response()->json(['request' => $this->presentRequest($request, $submission->freshOrFail()->setRelation('project', $project))]);
    }

    /**
     * Plain text, trimmed by the global TrimStrings middleware (so a
     * whitespace-only body arrives empty and fails `required`).
     *
     * @return array{body: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);
    }

    /**
     * A project or request the caller may not see is hidden entirely (404).
     * The bound project is attached to the request so later checks reuse it.
     */
    private function guardVisible(Request $request, Project $project, Submission $submission): void
    {
        $submission->setRelation('project', $project);
        if (! $this->actor($request)->can('view', $project) || ! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }
    }

    /**
     * The comment, plus the request row as `request`: a new comment moves the
     * request's comment count, so the SPA applies the request from the response.
     */
    private function respondWith(Request $request, SubmissionComment $comment, Project $project, Submission $submission, int $status = 200): JsonResponse
    {
        $comment->setRelation('submission', $submission)->load('author');

        return response()->json([
            'data' => (new SubmissionCommentResource($comment))->resolve($request),
            'request' => $this->presentRequest($request, $submission->freshOrFail()->setRelation('project', $project)),
        ], $status);
    }
}
