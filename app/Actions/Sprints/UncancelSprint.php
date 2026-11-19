<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A cancelled sprint is proposed again, to be approved again (which starts it
 * and moves its stories into it). Its stories stay where cancelling put them.
 */
final class UncancelSprint
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(Sprint $sprint, iterable $alongWith = []): void
    {
        if ($sprint->status !== SprintStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'status' => "Only a cancelled sprint is proposed again; this one is {$sprint->status->value}.",
            ]);
        }

        $sprint->update(['status' => SprintStatus::PROPOSED]);
        ProjectChanged::send($sprint->project, $sprint, $alongWith);
    }
}
