<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling ends a proposed or started sprint and sends every linked story
 * back to the backlog (a system move, past the story rules), their requests
 * following. A done or cancelled sprint stays as it is. Reached through the
 * cancel endpoint or a sprint write to `cancelled` (MoveSprint); the caller
 * checks the `cancel` ability.
 */
final class CancelSprint
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(Sprint $sprint, iterable $alongWith = []): void
    {
        if (! in_array(SprintStatus::CANCELLED, $sprint->status->transitionsTo(), true)) {
            throw ValidationException::withMessages([
                'status' => "A {$sprint->status->value} sprint cannot be cancelled.",
            ]);
        }

        DB::transaction(function () use ($sprint, $alongWith) {
            $sprint->update(['status' => SprintStatus::CANCELLED]);

            $moved = $sprint->moveStoriesTo(UserStoryStatus::BACKLOG);
            ProjectChanged::send($sprint->project, $sprint, $alongWith, $moved, Submission::followStories($moved->modelKeys()));
        });
    }
}
