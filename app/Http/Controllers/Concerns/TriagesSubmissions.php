<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Validation\ValidationException;

/**
 * Triage state changes, shared by the human and agent submission controllers so
 * both surfaces behave identically. The status follows the covering story:
 * attaching one makes the request `promoted` (or `done` if the story is done),
 * detaching returns it to `new`, and a request with a story can be neither
 * declined nor reopened by hand.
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
     * Decline or reopen: only for a request without a story, whose status is
     * then the product owner's call rather than the story's. A decline records
     * its (optional) reason for the requester; a reopen clears it.
     */
    protected function setUnlinkedStatus(Submission $submission, string $status, ?string $reason = null): void
    {
        if ($submission->user_story_id !== null) {
            throw ValidationException::withMessages([
                'user_story_id' => 'This request has a story attached, so it is promoted. Detach the story first.',
            ]);
        }

        $submission->update([
            'status' => $status,
            'decline_reason' => $status === SubmissionStatus::DECLINED ? $reason : null,
        ]);
        ProjectChanged::send($submission->project, $submission);
    }
}
