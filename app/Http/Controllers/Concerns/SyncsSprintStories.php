<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;

/**
 * Sprint ⇄ story linking and the status cascade, shared by the human and agent
 * sprint controllers so both surfaces behave identically. This is a system
 * action: statuses are set directly, without per-story transition checks.
 */
trait SyncsSprintStories
{
    /**
     * Link the sprint to the given story slugs, scoped to the project so a slug
     * from another project can't be attached. Null leaves the links untouched.
     * On a started sprint the change moves the stories too: one added is in the
     * sprint, one removed goes back to the backlog (the plan endpoint does the
     * same for a single story). Done and archived stories keep their status.
     *
     * @param  array<int, string>|null  $slugs
     */
    protected function syncStories(Sprint $sprint, Project $project, ?array $slugs): void
    {
        if ($slugs === null) {
            return;
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id');
        $changes = $sprint->stories()->sync($ids);

        if (! in_array($sprint->status, SprintStatus::started(), true)) {
            return;
        }

        $this->moveOpenStories($changes['attached'], UserStoryStatus::IN_SPRINT);
        $this->moveOpenStories($changes['detached'], UserStoryStatus::BACKLOG);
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

        $ids = UserStory::whereIn('id', $storyIds)
            ->whereNotIn('status', [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED])
            ->pluck('id');
        UserStory::whereIn('id', $ids)->update(['status' => $status]);

        // A mass update fires no model events, so the requests are synced here.
        Submission::followStories($ids);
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
     * Set every linked story to the given status, directly.
     */
    protected function moveStoriesTo(Sprint $sprint, string $status): void
    {
        $storyIds = $sprint->stories()->pluck('user_stories.id');
        UserStory::whereIn('id', $storyIds)->update(['status' => $status]);

        // A mass update fires no model events, so the requests are synced here.
        Submission::followStories($storyIds);
    }
}
