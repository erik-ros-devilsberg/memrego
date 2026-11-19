<?php

namespace App\Actions\WorkPackages;

use App\Actions\WorkPackages\Concerns\TakesWork;
use App\Events\ProjectChanged;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Validation\ValidationException;

/**
 * Its assignee starts the work package: `in_progress` tells everyone, their
 * other agents included, that it is taken. Only an assigned work package, and
 * only in a running sprint. Saves the work package with any edits the caller
 * made to it, in the one notification.
 */
final class StartWorkPackage
{
    use TakesWork;

    public function handle(WorkPackage $workPackage): void
    {
        $this->guard($workPackage);

        $workPackage->update(['status' => WorkPackageStatus::IN_PROGRESS]);
        ProjectChanged::send($workPackage->sprint->project, $workPackage);
    }

    public function guard(WorkPackage $workPackage): void
    {
        if ($workPackage->assignee_id === null) {
            throw ValidationException::withMessages([
                'status' => 'Only an assigned work package can be in progress.',
            ]);
        }
        if ($workPackage->getOriginal('status') !== WorkPackageStatus::IN_PROGRESS) {
            $this->refuseUnlessRunning($workPackage, 'status');
        }
    }
}
