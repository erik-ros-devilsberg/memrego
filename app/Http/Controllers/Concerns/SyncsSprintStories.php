<?php

namespace App\Http\Controllers\Concerns;

use App\Live\Presence;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Notifications\SprintReadyForReview;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sprint ⇄ story linking and the status cascade, shared by the human and agent
 * sprint controllers so both surfaces behave identically. This is a system
 * action: statuses are set without per-story transition checks. The caller
 * tells what moved (ProjectChanged) and lets the requests follow.
 */
trait SyncsSprintStories
{
    /**
     * Link the sprint to the given story slugs, scoped to the project so a slug
     * from another project can't be attached. Null leaves the links untouched.
     * On a started sprint the change moves the stories too: one added is in the
     * sprint, one removed goes back to the backlog (the plan endpoint does the
     * same for a single story). Done and archived stories keep their status, so
     * no request has to follow. The sprint tells it: its response brings them.
     * Returns the ids of the stories it took out.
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
            $sprint->touch();
        }

        if (in_array($sprint->status, SprintStatus::started(), true)) {
            $this->moveOpenStories($changes['attached'], UserStoryStatus::IN_SPRINT);
            $this->moveOpenStories($changes['detached'], UserStoryStatus::BACKLOG);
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
            ->update(['status' => $status]);
    }

    /**
     * Push the sprint's status down to its linked stories. Only cancelling has
     * a mapping (stories go back to the backlog); the others leave stories as
     * they are. Approving moves them to in_sprint itself (moveStoriesTo), since
     * a plain write to in progress (review back to running) must not. `done`
     * has none either: closing decides per story, and stories become done only
     * when the product owner accepts them. Returns the stories it moved.
     *
     * @return Collection<int, UserStory>
     */
    protected function cascadeStoryStatuses(Sprint $sprint): Collection
    {
        return $sprint->status === SprintStatus::CANCELLED
            ? $this->moveStoriesTo($sprint, UserStoryStatus::BACKLOG)
            : new Collection;
    }

    /**
     * Set every linked story to the given status, each through the model.
     * Returns the stories whose status changed.
     *
     * @return Collection<int, UserStory>
     */
    protected function moveStoriesTo(Sprint $sprint, string $status): Collection
    {
        return $sprint->stories()->get()
            ->each(fn (UserStory $story) => $story->update(['status' => $status]))
            ->filter(fn (UserStory $story) => $story->wasChanged('status'))
            ->values();
    }

    /**
     * A sprint just moved to review is for its product owners to accept. Those
     * in the app (Presence, asked once the change is committed) see it live;
     * the others get an email instead.
     */
    protected function tellOwnersWhenReadyForReview(Sprint $sprint): void
    {
        if (! $sprint->wasChanged('status') || $sprint->status !== SprintStatus::REVIEW) {
            return;
        }

        DB::afterCommit(function () use ($sprint) {
            $presence = app(Presence::class);
            $sprint->project->users()
                ->wherePivot('role', ProjectRole::PRODUCT_OWNER)
                ->get()
                ->reject(fn ($owner) => $presence->isOnline($owner))
                ->each(fn ($owner) => $owner->notify(new SprintReadyForReview($sprint)));
        });
    }
}
