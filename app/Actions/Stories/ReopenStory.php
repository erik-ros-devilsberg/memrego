<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A done story goes back to the backlog, its requests following. A done story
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

        $story->update(['status' => UserStoryStatus::BACKLOG]);
        ProjectChanged::send($story->project, $story, $alongWith, Submission::followStories([$story->id]));
    }
}
