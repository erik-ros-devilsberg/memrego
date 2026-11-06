<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\PresentsRequests;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionVote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Up/down votes on a request. Human-only by construction: these routes live on
 * the session surface (an agent token is rejected there). Any member who sees
 * the request votes, while it is open (new or promoted); a done or declined
 * request keeps its tally. A non-member gets a 404.
 */
class SubmissionVoteController extends Controller
{
    use PresentsRequests;

    /**
     * Cast or change the viewer's vote; the unique (request, user) index means
     * a re-vote replaces rather than duplicates.
     */
    public function vote(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardVisible($request, $submission);
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];
        $this->guardOpen($submission);

        $submission->votes()->updateOrCreate(
            ['user_id' => $this->actor($request)->id],
            ['value' => $direction === 'up' ? SubmissionVote::UP : SubmissionVote::DOWN],
        );

        return $this->respondWith($request, $project, $submission);
    }

    /**
     * Withdraw the viewer's vote. A no-op when they have not voted.
     */
    public function withdraw(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $this->guardVisible($request, $submission);
        $this->guardOpen($submission);

        $submission->votes()->where('user_id', $this->actor($request)->id)->first()?->delete();

        return $this->respondWith($request, $project, $submission);
    }

    /**
     * A request the caller may not see is hidden entirely (404).
     */
    private function guardVisible(Request $request, Submission $submission): void
    {
        if (! $this->actor($request)->can('view', $submission)) {
            abort(404);
        }
    }

    private function guardOpen(Submission $submission): void
    {
        if (! in_array($submission->status, SubmissionStatus::active(), true)) {
            throw ValidationException::withMessages(['status' => 'Only a new or promoted request takes votes.']);
        }
    }

    /**
     * The request row, as every request response. The tally is part of the
     * request: touching it saves the request, so the new tally is notified.
     */
    private function respondWith(Request $request, Project $project, Submission $submission): JsonResponse
    {
        $submission->touch();
        $submission->setRelation('project', $project);
        ProjectChanged::send($project, $submission);

        return response()->json(['data' => $this->presentRequest($request, $submission->freshOrFail()->setRelation('project', $project))]);
    }
}
