<?php

namespace App\Http\Controllers\Concerns;

use App\Actions\Stories\GuardSprintMove;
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
     * Refuse, before anything is written, adding a story that is in another
     * sprint: always while that sprint runs, and out of a proposed one unless
     * the request confirms the move ($move). See GuardSprintMove.
     *
     * @param  array<int, string>|null  $slugs
     */
    protected function refuseMoves(Project $project, ?Sprint $sprint, ?array $slugs, bool $move): void
    {
        if ($slugs === null) {
            return;
        }

        $stories = $project->stories()->whereIn('slug', $slugs)->whereNotNull('sprint_id')
            ->with('sprint:id,name,status')->orderBy('slug')->get();
        (new GuardSprintMove)->handle($stories, $sprint, $move, 'stories');
    }

    /**
     * Put the stories with the given slugs in the sprint, scoped to the project
     * so a slug from another project can't be added. Null leaves them
     * untouched; call refuseMoves() first. The stories follow as the plan
     * endpoint moves a single one: one added to a proposed sprint is shaping, to
     * a started one in the sprint, and one taken out of either goes back to the
     * backlog. Done and archived stories keep their status. A story's sprint is
     * part of the story, so every story added or removed is saved, once, and
     * returned, for the caller to tell and answer, followed by the sprints the
     * added stories left (touched: their stories changed).
     *
     * @param  array<int, string>|null  $slugs
     * @return Collection<int, UserStory|Sprint>
     */
    protected function syncStories(Sprint $sprint, Project $project, ?array $slugs): Collection
    {
        if ($slugs === null) {
            return new Collection;
        }

        $ids = $project->stories()->whereIn('slug', $slugs)->pluck('id')->all();
        $current = $sprint->stories()->pluck('id')->all();
        $left = UserStory::whereKey(array_diff($ids, $current))->whereNotNull('sprint_id')->distinct()->pluck('sprint_id')->all();
        $changes = [
            'attached' => array_values(array_diff($ids, $current)),
            'detached' => array_values(array_diff($current, $ids)),
        ];
        // Its stories are part of the sprint: changing them changes the sprint.
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            $sprint->touch();
        }

        $into = match (true) {
            $sprint->status === SprintStatus::PROPOSED => UserStoryStatus::SHAPING,
            $sprint->status->isStarted() => UserStoryStatus::IN_SPRINT,
            default => null,
        };

        // One save per story: its sprint, and its status where the sprint moves it.
        /** @var Collection<int, UserStory|Sprint> $changed */
        $changed = UserStory::whereKey([...$changes['attached'], ...$changes['detached']])
            ->orderBy('slug')
            ->get()
            ->each(function (UserStory $story) use ($sprint, $changes, $into) {
                $added = in_array($story->id, $changes['attached'], true);
                $status = $into === null || in_array($story->status, [UserStoryStatus::DONE, UserStoryStatus::ARCHIVED], true)
                    ? []
                    : ['status' => $added ? $into : UserStoryStatus::BACKLOG];
                $story->update(['sprint_id' => $added ? $sprint->id : null] + $status);
            });

        return $changed->concat(Sprint::whereKey($left)->orderBy('id')->get()->each(fn (Sprint $former) => $former->touch()));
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
