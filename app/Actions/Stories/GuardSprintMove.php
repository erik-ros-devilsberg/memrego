<?php

namespace App\Actions\Stories;

use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStory;
use Illuminate\Validation\ValidationException;

/**
 * A story is in one sprint at most, so adding it to a sprint takes it out of
 * the one it is in. Refused while that sprint runs (in progress or review), a
 * 422 on $key naming it. Out of a proposed sprint only when the request
 * confirms the move (`move`), a 422 on `move` otherwise. A story in no
 * sprint, or in a closed or cancelled one, moves freely. Called before
 * anything is written, on both surfaces: sprint create and update, and the
 * story's own sprint picker.
 */
final class GuardSprintMove
{
    /**
     * @param  iterable<UserStory>  $stories
     */
    public function handle(iterable $stories, ?Sprint $target, bool $move, string $key): void
    {
        $running = [];
        $proposed = [];
        foreach ($stories as $story) {
            $from = $story->sprint;
            if ($from === null || $from->id === $target?->id) {
                continue;
            }
            if (in_array($from->status, [SprintStatus::IN_PROGRESS, SprintStatus::REVIEW], true)) {
                $running[] = "Story {$story->slug} is in the running sprint \"{$from->name}\" and cannot move to another sprint.";
            } elseif ($from->status === SprintStatus::PROPOSED) {
                $proposed[] = "Story {$story->slug} is in the proposed sprint \"{$from->name}\"; moving it takes it out of that sprint.";
            }
        }

        if ($running !== []) {
            throw ValidationException::withMessages([$key => implode(' ', $running)]);
        }
        if ($proposed !== [] && ! $move) {
            throw ValidationException::withMessages(['move' => implode(' ', $proposed)]);
        }
    }
}
