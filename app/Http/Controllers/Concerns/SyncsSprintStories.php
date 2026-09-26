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
     *
     * @param  array<int, string>|null  $slugs
     */
    protected function syncStories(Sprint $sprint, Project $project, ?array $slugs): void
    {
        if ($slugs === null) {
            return;
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id');
        $sprint->stories()->sync($ids);
    }

    /**
     * Push the sprint's status down to its linked stories. Statuses without a
     * mapping (proposed, in_progress, review) leave stories as they are. `done`
     * has none either: closing decides per story, and stories become done only
     * when the product owner accepts them.
     */
    protected function cascadeStoryStatuses(Sprint $sprint): void
    {
        $map = [
            SprintStatus::APPROVED => UserStoryStatus::IN_SPRINT,
            SprintStatus::CANCELLED => UserStoryStatus::BACKLOG,
        ];

        $target = $map[$sprint->status] ?? null;
        if ($target === null) {
            return;
        }

        $storyIds = $sprint->stories()->pluck('user_stories.id');
        UserStory::whereIn('id', $storyIds)->update(['status' => $target]);

        // A mass update fires no model events, so the requests are synced here.
        Submission::followStories($storyIds);
    }
}
