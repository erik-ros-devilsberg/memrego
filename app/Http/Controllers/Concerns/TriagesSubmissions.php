<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Submission;
use App\Models\SubmissionStatus;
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
    protected function promoteWithStory(Submission $submission, int $storyId): void
    {
        $submission->update(['user_story_id' => $storyId, 'decline_reason' => null]);

        Submission::followStories([$storyId]);
    }

    protected function demoteWithoutStory(Submission $submission): void
    {
        $submission->update([
            'user_story_id' => null,
            'status' => SubmissionStatus::NEW,
        ]);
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
    }
}
