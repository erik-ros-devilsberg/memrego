<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sprint ⇄ story linking, shared by the human and agent sprint controllers so
 * both surfaces behave identically. This is a system action: statuses are set
 * without per-story transition checks. The status moves of the sprint itself
 * are the actions in App\Actions\Sprints.
 */
trait SyncsSprintStories
{
    /**
     * Link the sprint to the given story slugs, scoped to the project so a slug
     * from another project can't be attached. Null leaves the links untouched.
     * The stories follow as the plan endpoint moves a single one: one added to a
     * proposed sprint is shaping, to a started one in the sprint, and one taken
     * out of either goes back to the backlog. Done and archived stories keep
     * their status. A story's sprint is part of the story, so every story added
     * or removed is saved (touched) and returned, for the caller to tell and
     * answer.
     *
     * @param  array<int, string>|null  $slugs
     * @return Collection<int, UserStory>
     */
    protected function syncStories(Sprint $sprint, Project $project, ?array $slugs): Collection
    {
        if ($slugs === null) {
            return new Collection;
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id');
        $changes = $sprint->stories()->sync($ids);

        // Its stories are part of the sprint: changing them changes the sprint.
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            $sprint->touch();
        }

        $into = match (true) {
            $sprint->status === SprintStatus::PROPOSED => UserStoryStatus::SHAPING,
            $sprint->status->isStarted() => UserStoryStatus::IN_SPRINT,
            default => null,
        };
        if ($into !== null) {
            $this->moveOpenStories($changes['attached'], $into);
            $this->moveOpenStories($changes['detached'], UserStoryStatus::BACKLOG);
        }

        return UserStory::whereKey([...$changes['attached'], ...$changes['detached']])
            ->orderBy('slug')
            ->get()
            ->each(fn (UserStory $story) => $story->touch());
    }

    /**
     * Set the given stories to a status, leaving done and archived ones alone.
     * Each is saved through the model; the ones it moved are returned.
     *
     * @param  array<int, int>  $storyIds
     * @return Collection<int, UserStory>
     */
    protected function moveOpenStories(array $storyIds, UserStoryStatus $status): Collection
    {
        if ($storyIds === []) {
            return new Collection;
        }

        return UserStory::whereIn('id', $storyIds)
            ->whereNotIn('status', [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED])
            ->get()
            ->each(fn (UserStory $story) => $story->update(['status' => $status]));
    }
}
