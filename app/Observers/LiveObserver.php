<?php

namespace App\Observers;

use App\Events\ProjectChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Live updates: pushes every create, update and delete of the models it
 * observes (sprints, stories, work packages, requests), whichever surface made
 * it (the dashboard or an agent). The push waits for the transaction to commit,
 * skips the browser tab that made the change (the X-Socket-ID header), and
 * never fails the write: a push server that is down is reported, not thrown.
 * Mass updates skip model events; they push nothing of their own.
 */
class LiveObserver
{
    public function created(Model $item): void
    {
        $this->push($item, 'created');
    }

    public function updated(Model $item): void
    {
        $this->push($item, 'updated');
    }

    public function deleted(Model $item): void
    {
        $this->push($item, 'deleted');
    }

    private function push(Model $item, string $action): void
    {
        // Built now, while the model still knows what changed (wasChanged).
        $event = new ProjectChanged($item, $action);
        DB::afterCommit(fn () => rescue(function () use ($event) {
            // A pending broadcast sends when it is destroyed: here, inside rescue.
            broadcast($event)->toOthers();
        }));
    }
}
