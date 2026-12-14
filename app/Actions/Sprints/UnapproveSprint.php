<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStoryStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taking back an approval, for a sprint approved by mistake: a running sprint
 * is proposed again, its approval cleared and its stories back to shaping.
 * Work packages keep their status. Refused once a story is accepted, which
 * this would undo. Human only, like approve: the policy refuses a token and
 * the agent API has no route to it.
 */
final class UnapproveSprint
{
    public function handle(Sprint $sprint): void
    {
        if ($sprint->status !== SprintStatus::IN_PROGRESS) {
            throw ValidationException::withMessages([
                'status' => "Only a running sprint has its approval taken back; this one is {$sprint->status->value}.",
            ]);
        }

        if ($sprint->stories()->where('status', UserStoryStatus::DONE)->exists()) {
            throw ValidationException::withMessages([
                'status' => 'A story in this sprint is accepted, so its approval cannot be taken back.',
            ]);
        }

        DB::transaction(function () use ($sprint) {
            $sprint->update([
                'status' => SprintStatus::PROPOSED,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            $moved = $sprint->moveStoriesTo(UserStoryStatus::SHAPING);
            ProjectChanged::send($sprint->project, $sprint, $moved, Submission::followStories($moved->modelKeys()));
        });
    }
}
