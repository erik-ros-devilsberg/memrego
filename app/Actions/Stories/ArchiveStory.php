<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Archiving takes a story off the board (a story is never hard deleted); its
 * requests follow. Every status may be archived, an archived story again too.
 * Reached through destroy or a story write to `archived` (MoveStory).
 */
final class ArchiveStory
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(UserStory $story, iterable $alongWith = []): void
    {
        $story->update(['status' => UserStoryStatus::ARCHIVED]);
        ProjectChanged::send($story->project, $story, $alongWith, Submission::followStories($story->wasChanged('status') ? [$story->id] : []));
    }
}
