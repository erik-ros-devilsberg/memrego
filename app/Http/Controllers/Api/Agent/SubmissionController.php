<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\UpdateSubmissionRequest;
use App\Http\Requests\StoreSubmissionRequest;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The agent-facing submissions surface. The `ability:` middleware on the route
 * already proved the token may act on this project's submissions, so there is
 * no membership policy here. Two powers deliberately exceed the capture-only
 * human surface: `update` can triage (change status) and `destroy` hard-deletes.
 * Reads are blanket project-wide and payloads are lean (no `can` blocks).
 */
class SubmissionController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        // The whole intake queue — not filtered to the owning human.
        return response()->json([
            'data' => $project->submissions()->latest()->get(),
        ]);
    }

    public function show(Project $project, Submission $submission): JsonResponse
    {
        return response()->json(['data' => $submission]);
    }

    public function store(StoreSubmissionRequest $request, Project $project): JsonResponse
    {
        $submission = $project->submissions()->create($request->validated() + [
            // The token's owning human is recorded as the submitter.
            'user_id' => $request->user()->id,
            'status' => SubmissionStatus::NEW,
        ]);

        return response()->json(['data' => $submission], 201);
    }

    public function update(UpdateSubmissionRequest $request, Project $project, Submission $submission): JsonResponse
    {
        // Triage lives here: the request permits a `status` change the human
        // surface never exposes.
        $submission->update($request->validated());

        return response()->json(['data' => $submission->fresh()]);
    }

    public function destroy(Project $project, Submission $submission): Response
    {
        // Hard delete — the agent surface can purge the intake queue.
        $submission->delete();

        return response()->noContent();
    }
}
