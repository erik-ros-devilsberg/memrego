<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The product owner signs off (closes) a started sprint. No choices: a story
 * already accepted is recorded as `accepted`, every other story goes back to
 * the backlog and is recorded as `returned`, and work packages stay as they
 * are. The closed sprint keeps its story links as history. Human only: the
 * policy refuses a token, and the agent API has no route to it.
 */
final class CloseSprint
{
    public function handle(Sprint $sprint, User $actor): void
    {
        if (! in_array(SprintStatus::DONE, $sprint->status->transitionsTo(), true)) {
            throw ValidationException::withMessages([
                'status' => "A {$sprint->status->value} sprint cannot be closed.",
            ]);
        }

        DB::transaction(function () use ($sprint, $actor) {
            $sprint->update([
                'status' => SprintStatus::DONE,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ]);

            $returned = [];
            foreach ($sprint->stories as $story) {
                $accepted = $story->status === UserStoryStatus::DONE;

                if (! $accepted) {
                    $story->update(['status' => UserStoryStatus::BACKLOG]);
                    $returned[] = $story;
                }

                $sprint->stories()->updateExistingPivot($story->id, [
                    'outcome' => $accepted ? Sprint::OUTCOME_ACCEPTED : Sprint::OUTCOME_RETURNED,
                ]);
            }

            $requests = Submission::followStories(array_map(fn (UserStory $story) => $story->id, $returned));
            ProjectChanged::send($sprint->project, $sprint, $returned, $requests);
        });
    }
}
