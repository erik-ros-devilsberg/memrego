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
 * already accepted stays in it, every other story leaves it for the backlog,
 * and work packages stay as they are. Human only: the policy refuses a token,
 * and the agent API has no route to it.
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
                if ($story->status !== UserStoryStatus::DONE) {
                    $story->update(['status' => UserStoryStatus::BACKLOG, 'sprint_id' => null]);
                    $returned[] = $story;
                }
            }

            $requests = Submission::followStories(array_map(fn (UserStory $story) => $story->id, $returned));
            ProjectChanged::send($sprint->project, $sprint, $returned, $requests);
        });
    }
}
