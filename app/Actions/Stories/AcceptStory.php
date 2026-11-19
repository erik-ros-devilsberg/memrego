<?php

namespace App\Actions\Stories;

use App\Events\ProjectChanged;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The product owner accepts a story in a sprint: it becomes done, its requests
 * follow, and what was ticked is recorded (StoryAcceptance), each acceptance
 * criterion and Definition of Done item with whether it was met. The ticks are
 * a record, not a gate: an unticked item never refuses the accept. Human only:
 * the policy refuses a token, and the agent API has no route to it.
 */
final class AcceptStory
{
    /**
     * @param  array<int, bool>  $criteria  ticks by position in the story's acceptance criteria
     * @param  array<int, bool>  $definitionOfDone  ticks by position in the project's Definition of Done
     */
    public function handle(UserStory $story, User $actor, array $criteria = [], array $definitionOfDone = []): void
    {
        if ($story->status !== UserStoryStatus::IN_SPRINT) {
            throw ValidationException::withMessages([
                'status' => "Only a story in a sprint can be accepted; this one is {$story->status->value}.",
            ]);
        }

        DB::transaction(function () use ($story, $actor, $criteria, $definitionOfDone) {
            $story->update(['status' => UserStoryStatus::DONE]);
            $story->acceptances()->create([
                'accepted_by' => $actor->id,
                'criteria' => $this->ticked($story->acceptance_criteria, $criteria),
                'definition_of_done' => $this->ticked($story->project->definition_of_done, $definitionOfDone),
            ]);

            ProjectChanged::send($story->project, $story, Submission::followStories([$story->id]));
        });
    }

    /**
     * Each item with whether it was ticked; a tick missing (or for an item that
     * is gone) counts as not met.
     *
     * @param  list<string>  $items
     * @param  array<int, bool>  $ticks
     * @return list<array{item: string, met: bool}>
     */
    private function ticked(array $items, array $ticks): array
    {
        return array_map(
            fn (string $item, int $index) => ['item' => $item, 'met' => $ticks[$index] ?? false],
            $items,
            array_keys($items),
        );
    }
}
