<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesSubmissionImages;
use App\Http\Controllers\Concerns\PagesOnRequest;
use App\Http\Controllers\Concerns\PresentsRequests;
use App\Http\Controllers\Concerns\TriagesSubmissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSubmissionStoryRequest;
use App\Http\Requests\DeclineSubmissionRequest;
use App\Http\Requests\DestroySubmissionsRequest;
use App\Http\Requests\MoveSubmissionRequest;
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
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionController extends Controller
{
    use ManagesSubmissionImages, PagesOnRequest, PresentsRequests, TriagesSubmissions;

    /**
     * Delete several requests of the project at once (POST, ids in the body).
     * All must belong to the project; a foreign id refuses the whole batch.
     */
    public function destroyMany(DestroySubmissionsRequest $request, Project $project): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('deleteMany', [Submission::class, $project]);

        // One by one, so each request's images go with it (Submission's deleting hook).
        $deleted = $project->submissions()->whereIn('id', $request->validated('ids'))->get()->each->delete();
        ProjectChanged::send($project, $deleted);

        return response()->noContent();
    }

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $user = $this->actor($request);
        // Every member sees the whole queue. Eager-load the row (covering story,
        // filer, images, votes) so a queue of N submissions costs constant queries.
        $query = $project->submissions()->withRowFor($user->id)->latest();

        $query->filtered($request->only(['status', 'type', 'q']));

        // Hand every row the already-bound project so the per-row `can` check
        // doesn't lazy-load it.
        [$submissions, $paging] = $this->pageOnRequest($query, $request);
        $submissions->each(fn (Submission $submission) => $submission->setRelation('project', $project));

        return response()->json([
            'data' => $submissions->map(fn (Submission $s) => $this->presentRequest($request, $s)),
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
        if (! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }

        return response()->json(['data' => $this->presentRequest($request, $submission)]);
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Submission::class, $project]);

        $submission = $project->submissions()->create($request->validated() + [
            'user_id' => $this->actor($request)->id,
            'status' => SubmissionStatus::NEW,
        ]);
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->presentRequest($request, $submission)], 201);
    }

    public function update(UpdateSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $this->authorize('update', $submission);

        $submission->update($request->validated());
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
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

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())], 201);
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

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    public function attachStory(AttachSubmissionStoryRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->promoteWithStory($submission, $request->integer('user_story_id'));

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    public function detachStory(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->demoteWithoutStory($submission);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    /**
     * Move a request filed in the wrong project to the right one. It keeps its
     * type, title, body, status, submitter and images (their files stay where
     * they are: the path is a storage key, not an address). A request with a
     * story attached belongs to that story's project and stays.
     */
    public function move(MoveSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $target = Project::where('slug', $request->validated('project'))->firstOrFail();
        $this->authorize('move', [$submission, $target]);

        if ($submission->user_story_id !== null) {
            throw ValidationException::withMessages([
                'project' => 'A request with a story attached cannot be moved. Detach the story first.',
            ]);
        }

        $submission->update(['project_id' => $target->id]);
        ProjectChanged::sendMoved($submission, $project, $target);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    public function decline(DeclineSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::DECLINED, $request->validated('reason'));

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    public function reopen(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::NEW);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    /**
     * Done by hand, with or without a story; reopen takes it back to new.
     */
    public function done(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('triage', $submission);

        $this->setStatusByHand($submission, SubmissionStatus::DONE);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail())]);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
