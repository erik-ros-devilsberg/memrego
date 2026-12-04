<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The status of a plain sprint write (update, human or agent), handed to the
 * action of that move. A move with no action of its own is refused: approve
 * starts a sprint, close finishes it, nothing leaves done, and a cancelled
 * sprint only goes back to proposed.
 * Without a move it just tells the write. Either way the call sends one
 * notification, the sprint first, then $alongWith.
 */
final class MoveSprint
{
    public function __construct(
        private CancelSprint $cancel,
        private SendSprintToReview $toReview,
        private SendSprintBack $back,
        private UncancelSprint $uncancel,
    ) {}

    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed
     */
    public function handle(Sprint $sprint, ?SprintStatus $to, iterable $alongWith = []): void
    {
        $from = $sprint->status;

        match (true) {
            $to === null, $to === $from => ProjectChanged::send($sprint->project, $sprint, $alongWith),
            $to === SprintStatus::CANCELLED => $this->cancel->handle($sprint, null, $alongWith),
            $to === SprintStatus::REVIEW => $this->toReview->handle($sprint, $alongWith),
            $to === SprintStatus::IN_PROGRESS => $this->back->handle($sprint, $alongWith),
            $to === SprintStatus::PROPOSED => $this->uncancel->handle($sprint, $alongWith),
            default => throw ValidationException::withMessages([
                'status' => "A {$from->value} sprint cannot become {$to->value}.",
            ]),
        };
    }
}
