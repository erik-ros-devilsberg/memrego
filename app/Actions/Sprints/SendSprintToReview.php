<?php

namespace App\Actions\Sprints;

use App\Events\ProjectChanged;
use App\Live\Presence;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Notifications\SprintReadyForReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A running sprint's work is finished: it goes to review, for its product
 * owners to sign off. Those in the app (Presence, asked once the change is
 * committed) see it live; the others get an email. Stories stay as they are.
 */
final class SendSprintToReview
{
    /**
     * @param  iterable<Model>  $alongWith  what the same call already changed, told in its one notification
     */
    public function handle(Sprint $sprint, iterable $alongWith = []): void
    {
        if ($sprint->status !== SprintStatus::IN_PROGRESS) {
            throw ValidationException::withMessages([
                'status' => "Only a running sprint goes to review; this one is {$sprint->status->value}.",
            ]);
        }

        DB::transaction(function () use ($sprint, $alongWith) {
            $sprint->update(['status' => SprintStatus::REVIEW]);
            ProjectChanged::send($sprint->project, $sprint, $alongWith);

            DB::afterCommit(function () use ($sprint) {
                $presence = app(Presence::class);
                $sprint->project->users()
                    ->wherePivot('role', ProjectRole::PRODUCT_OWNER)
                    ->get()
                    ->reject(fn ($owner) => $presence->isOnline($owner))
                    ->each(fn ($owner) => $owner->notify(new SprintReadyForReview($sprint)));
            });
        });
    }
}
