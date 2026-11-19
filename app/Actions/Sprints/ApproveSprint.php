<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStoryStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approving the plan starts the sprint: it moves straight to in progress,
 * records who and when, and its stories go in_sprint, their requests
 * following. Only a proposed sprint is approved: approving a started or
 * finished one again would move its accepted stories back. Human only: the
 * policy refuses a token, and the agent API has no route to it.
 */
final class ApproveSprint
{
    public function handle(Sprint $sprint, User $actor): void
    {
        if ($sprint->status !== SprintStatus::PROPOSED) {
            throw ValidationException::withMessages([
                'status' => "Only a proposed sprint can be approved; this one is {$sprint->status->value}.",
            ]);
        }

        DB::transaction(function () use ($sprint, $actor) {
            $sprint->update([
                'status' => SprintStatus::IN_PROGRESS,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            $moved = $sprint->moveStoriesTo(UserStoryStatus::IN_SPRINT);
            ProjectChanged::send($sprint->project, $sprint, $moved, Submission::followStories($moved->modelKeys()));
        });
    }
}
