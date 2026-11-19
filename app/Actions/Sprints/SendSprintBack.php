<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A sprint in review goes back to running (Send back): more work serves its
 * goal. Stories stay as they are. This is not a start: only approving starts
 * a sprint, so a sprint outside review cannot get here.
 */
final class SendSprintBack
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(Sprint $sprint, iterable $alongWith = []): void
    {
        if ($sprint->status !== SprintStatus::REVIEW) {
            throw ValidationException::withMessages([
                'status' => "Only approving a sprint starts it; a {$sprint->status->value} sprint cannot become in_progress.",
            ]);
        }

        $sprint->update(['status' => SprintStatus::IN_PROGRESS]);
        ProjectChanged::send($sprint->project, $sprint, $alongWith);
    }
}
