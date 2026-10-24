<?php

namespace App\Observers;

use App\Live\LiveChanges;
use Illuminate\Database\Eloquent\Model;

/**
 * Live updates: records every create, update and delete of the models it
 * observes (sprints, stories, work packages, requests), whichever surface made
 * it, for the call's one notification (App\Live\LiveChanges). Mass updates
 * skip model events, so nothing writes past the model.
 */
class LiveObserver
{
    public function __construct(private LiveChanges $changes) {}

    public function created(Model $item): void
    {
        $this->changes->record($item, 'created');
    }

    public function updated(Model $item): void
    {
        $this->changes->record($item, 'updated');
    }

    public function deleted(Model $item): void
    {
        $this->changes->record($item, 'deleted');
    }
}
