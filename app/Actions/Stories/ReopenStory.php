<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A done story goes back to the backlog, out of its sprint, its requests
 * following. A done story
 * never regresses silently: the write must say `reopen` (MoveStory checks it).
 */
final class ReopenStory
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(UserStory $story, iterable $alongWith = []): void
    {
        if ($story->status !== UserStoryStatus::DONE) {
            throw ValidationException::withMessages([
                'status' => "Only a done story is reopened; this one is {$story->status->value}.",
            ]);
        }

        // Back in the backlog, the story leaves the sprint it was accepted in.
        $left = $story->sprint;
        $story->update(['status' => UserStoryStatus::BACKLOG, 'sprint_id' => null]);
        $left?->touch();
        ProjectChanged::send($story->project, $story, $alongWith, array_filter([$left]), Submission::followStories([$story->id]));
    }
}
