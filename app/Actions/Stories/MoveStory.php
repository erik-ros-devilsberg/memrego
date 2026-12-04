<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The status of a plain story write (update, human or agent). Archiving and
 * reopening go to their own actions; the other moves follow the map
 * (UserStoryStatus::transitionsTo()) and are refused otherwise. `done` is only
 * reached by accepting (AcceptStory). Without a move it just tells the write.
 * Either way the call sends one notification, the story first, then
 * $alongWith, then the requests that followed.
 */
final class MoveStory
{
    public function __construct(
        private ArchiveStory $archive,
        private ReopenStory $reopen,
    ) {}

    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed
     */
    public function handle(UserStory $story, ?UserStoryStatus $to, bool $reopen = false, iterable $alongWith = []): void
    {
        $from = $story->status;

        if ($to === null || $to === $from) {
            ProjectChanged::send($story->project, $story, $alongWith);

            return;
        }
        $this->refuseIllegal($story, $to, $reopen);

        match (true) {
            $to === UserStoryStatus::ARCHIVED => $this->archive->handle($story, $alongWith),
            $from === UserStoryStatus::DONE => $this->reopen->handle($story, $alongWith),
            default => $this->move($story, $to, $alongWith),
        };
    }

    /**
     * A 422 on `status` unless the map allows the move. Callers with rules of
     * their own on top (the agent surface's `ready`) check this first, so an
     * illegal move reads the same on both surfaces.
     */
    public function refuseIllegal(UserStory $story, UserStoryStatus $to, bool $reopen = false): void
    {
        $from = $story->status;

        if (! $from->canMoveTo($to, $reopen) || ($to === UserStoryStatus::DONE && $from !== $to)) {
            throw ValidationException::withMessages([
                'status' => "Illegal status transition from {$from->value} to {$to->value}."
                    .($from === UserStoryStatus::DONE ? ' Pass reopen=true to reopen a done story.' : ''),
            ]);
        }
    }

    /**
     * @param  iterable<Model>  $alongWith
     */
    private function move(UserStory $story, UserStoryStatus $to, iterable $alongWith): void
    {
        // Back in the backlog, the story is in no sprint; that sprint changes too.
        $left = $to === UserStoryStatus::BACKLOG ? $story->sprint : null;
        $story->update(['status' => $to] + ($left === null ? [] : ['sprint_id' => null]));
        $left?->touch();
        ProjectChanged::send($story->project, $story, $alongWith, array_filter([$left]), Submission::followStories([$story->id]));
    }
}
