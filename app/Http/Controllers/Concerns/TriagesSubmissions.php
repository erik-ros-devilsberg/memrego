<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;

/**
 * Triage state changes, shared by the human and agent submission controllers so
 * both surfaces behave identically. The status follows the covering story:
 * attaching one makes the request `promoted` (or `done` if the story is done),
 * detaching returns it to `new`. The product owner may also set the status by
 * hand (decline, reopen, done), until the story moves again.
 * Authorization (`triage`) stays in the controllers.
 */
trait TriagesSubmissions
{
    /**
     * Promote the request under the story; it follows the story's status
     * (done while the story is done).
     */
    protected function promoteWithStory(Submission $submission, int $storyId): void
    {
        $done = UserStory::whereKey($storyId)->where('status', UserStoryStatus::DONE)->exists();
        $submission->update([
            'user_story_id' => $storyId,
            'status' => $done ? SubmissionStatus::DONE : SubmissionStatus::PROMOTED,
            'decline_reason' => null,
        ]);
        ProjectChanged::send($submission->project, $submission);
    }

    protected function demoteWithoutStory(Submission $submission): void
    {
        $submission->update([
            'user_story_id' => null,
            'status' => SubmissionStatus::NEW,
        ]);
        ProjectChanged::send($submission->project, $submission);
    }

    /**
     * Decline, reopen or done, by hand: the product owner's call, with or
     * without a story. An attached story stays attached, and its next status
     * change sets the request's status again (Submission::followStories). A
     * decline records its (optional) reason for the requester; the others
     * clear it.
     */
    protected function setStatusByHand(Submission $submission, string $status, ?string $reason = null): void
    {
        $submission->update([
            'status' => $status,
            'decline_reason' => $status === SubmissionStatus::DECLINED ? $reason : null,
        ]);
        ProjectChanged::send($submission->project, $submission);
    }
}
