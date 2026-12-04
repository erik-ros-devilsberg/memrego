<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Archiving takes a story off the board (a story is never hard deleted) and
 * out of an open sprint; its requests follow. Every status may be archived, an archived story again too.
 * Reached through destroy or a story write to `archived` (MoveStory).
 */
final class ArchiveStory
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(UserStory $story, iterable $alongWith = []): void
    {
        // An archived story leaves an open sprint; a closed one keeps it.
        $left = $story->sprint !== null && in_array($story->sprint->status, SprintStatus::open(), true) ? $story->sprint : null;
        $story->update(['status' => UserStoryStatus::ARCHIVED] + ($left === null ? [] : ['sprint_id' => null]));
        $left?->touch();
        ProjectChanged::send($story->project, $story, $alongWith, array_filter([$left]), Submission::followStories($story->wasChanged('status') ? [$story->id] : []));
    }
}
