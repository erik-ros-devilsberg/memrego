<?php

namespace App\Http\Controllers\Concerns;

use App\Live\LiveChanges;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;

/**
 * Sprint ⇄ story linking and the status cascade, shared by the human and agent
 * sprint controllers so both surfaces behave identically. This is a system
 * action: statuses are set without per-story transition checks, but each story
 * is saved through the model, so its requests follow (UserStory's hook) and
 * the call's one notification lists it after the sprint.
 */
trait SyncsSprintStories
{
    /**
     * Link the sprint to the given story slugs, scoped to the project so a slug
     * from another project can't be attached. Null leaves the links untouched.
     * On a started sprint the change moves the stories too: one added is in the
     * sprint, one removed goes back to the backlog (the plan endpoint does the
     * same for a single story). Done and archived stories keep their status.
     * Returns the ids of the stories it took out, which left the sprint but
     * may have moved.
     *
     * @param  array<int, string>|null  $slugs
     * @return array<int, int>
     */
    protected function syncStories(Sprint $sprint, Project $project, ?array $slugs): array
    {
        if ($slugs === null) {
            return [];
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id');
        $changes = $sprint->stories()->sync($ids);

        // Its stories are part of the sprint: changing them changes the sprint.
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            $sprint->markChanged();
        }

        // The stories move with it, but the sprint communicates that: they are
        // not listed in the notification (fetching the sprint brings them).
        if (in_array($sprint->status, SprintStatus::started(), true)) {
            app(LiveChanges::class)->quietly(function () use ($changes) {
                $this->moveOpenStories($changes['attached'], UserStoryStatus::IN_SPRINT);
                $this->moveOpenStories($changes['detached'], UserStoryStatus::BACKLOG);
            });
        }

        return $changes['detached'];
    }

    /**
     * Set the given stories to a status, leaving done and archived ones alone.
     *
     * @param  array<int, int>  $storyIds
     */
    private function moveOpenStories(array $storyIds, string $status): void
    {
        if ($storyIds === []) {
            return;
        }

        UserStory::whereIn('id', $storyIds)
            ->whereNotIn('status', [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED])
            ->get()
            ->each(fn (UserStory $story) => $story->update(['status' => $status]));
    }

    /**
     * Push the sprint's status down to its linked stories. Only cancelling has
     * a mapping (stories go back to the backlog); the others leave stories as
     * they are. Approving moves them to in_sprint itself (moveStoriesTo), since
     * a plain write to in progress (review back to running) must not. `done`
     * has none either: closing decides per story, and stories become done only
     * when the product owner accepts them.
     */
    protected function cascadeStoryStatuses(Sprint $sprint): void
    {
        if ($sprint->status === SprintStatus::CANCELLED) {
            $this->moveStoriesTo($sprint, UserStoryStatus::BACKLOG);
        }
    }

    /**
     * Set every linked story to the given status, each through the model.
     */
    protected function moveStoriesTo(Sprint $sprint, string $status): void
    {
        $sprint->stories()->get()->each(fn (UserStory $story) => $story->update(['status' => $status]));
    }
}
