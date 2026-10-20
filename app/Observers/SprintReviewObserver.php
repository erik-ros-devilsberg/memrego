<?php

namespace App\Observers;

use App\Live\Presence;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Notifications\SprintReadyForReview;
use Illuminate\Support\Facades\DB;

/**
 * A sprint moved to review is for its product owners to accept. Those in the
 * app (Presence, asked once the change is committed) see it pushed live like
 * any change (LiveObserver); the others get an email instead.
 */
class SprintReviewObserver
{
    public function updated(Sprint $sprint): void
    {
        if (! $sprint->wasChanged('status') || $sprint->status !== 'review') {
            return;
        }

        DB::afterCommit(function () use ($sprint) {
            $presence = app(Presence::class);
            $sprint->project->users()
                ->wherePivot('role', ProjectRole::PRODUCT_OWNER)
                ->get()
                ->reject(fn ($owner) => $presence->isOnline($owner))
                ->each(fn ($owner) => $owner->notify(new SprintReadyForReview($sprint)));
        });
    }
}
