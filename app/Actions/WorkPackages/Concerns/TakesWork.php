<?php

namespace App\Actions\WorkPackages\Concerns;

use App\Events\ProjectChanged;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The two rules of taking work, shared by the work-package actions: work is
 * taken only from a running sprint, and a change of assignee lands only if
 * nobody changed it in the meantime.
 */
trait TakesWork
{
    /**
     * Work is taken only from a running sprint, for everyone (admins too): a
     * proposed sprint is not approved yet, and review, done and cancelled ones
     * are over. Giving work back (releasing) stays open.
     */
    private function refuseUnlessRunning(WorkPackage $workPackage, string $field): void
    {
        $sprint = $workPackage->sprint;
        if (! $sprint->isRunning()) {
            throw ValidationException::withMessages([
                $field => "Work is taken only from a running sprint; this one is {$sprint->status->value}.",
            ]);
        }
    }

    /**
     * Set the assignee and status. The write only lands if the assignee is still
     * the one this copy was read with: the row is locked and read again in a
     * transaction, then saved through the model. Parallel claims are the point
     * of work packages, so a loser gets a 409 rather than silently overwriting.
     */
    private function setAssignee(WorkPackage $workPackage, ?User $to, WorkPackageStatus $status): WorkPackage
    {
        $readWith = $workPackage->assignee_id;
        $sprint = $workPackage->sprint;

        $saved = DB::transaction(function () use ($workPackage, $readWith, $sprint, $to, $status) {
            $locked = WorkPackage::lockForUpdate()->findOrFail($workPackage->id);
            if ($locked->assignee_id !== $readWith) {
                abort(409, 'The work package was reassigned by someone else in the meantime. Reload it and try again.');
            }

            $locked->setRelation('sprint', $sprint)->update(['assignee_id' => $to?->id, 'status' => $status]);

            return $locked;
        });
        ProjectChanged::send($sprint->project, $saved);

        return $saved;
    }
}
