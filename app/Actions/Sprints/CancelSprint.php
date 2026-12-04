<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling ends a proposed or started sprint and empties it. Each story in
 * it is archived or goes back to the backlog, as $choices says (story slug to
 * `archive` or `backlog`; a system move, past the story rules), its requests
 * following. Every story needs a choice: the cancel endpoint sends them, and
 * a write to `cancelled` (MoveSprint, both surfaces) sends none ($choices
 * null), so it cancels only a sprint whose stories were moved out first. A
 * done or cancelled sprint stays as it is. The caller checks the `cancel`
 * ability.
 */
final class CancelSprint
{
    /**
     * @param  array<string, string>|null  $choices
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(Sprint $sprint, ?array $choices, iterable $alongWith = []): void
    {
        if (! in_array(SprintStatus::CANCELLED, $sprint->status->transitionsTo(), true)) {
            throw ValidationException::withMessages([
                'status' => "A {$sprint->status->value} sprint cannot be cancelled.",
            ]);
        }

        $stories = $sprint->stories()->orderBy('slug')->get();
        $unchosen = $stories->reject(fn (UserStory $story) => isset($choices[$story->slug]))->pluck('slug');
        if ($unchosen->isNotEmpty()) {
            throw ValidationException::withMessages($choices === null
                ? ['status' => "The sprint still has stories: {$unchosen->implode(', ')}. Send each back to the backlog or archive it first."]
                : ['stories' => "Choose archive or backlog for: {$unchosen->implode(', ')}."]);
        }

        DB::transaction(function () use ($sprint, $stories, $choices, $alongWith) {
            $sprint->update(['status' => SprintStatus::CANCELLED]);

            $chosen = $choices ?? [];
            $stories->each(fn (UserStory $story) => $story->update([
                'status' => ($chosen[$story->slug] ?? null) === 'archive' ? UserStoryStatus::ARCHIVED : UserStoryStatus::BACKLOG,
                'sprint_id' => null,
            ]));
            ProjectChanged::send($sprint->project, $sprint, $alongWith, $stories, Submission::followStories($stories->modelKeys()));
        });
    }
}
