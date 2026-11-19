<?php

namespace App\Actions\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Validation\ValidationException;

/**
 * The work package is done. A done work package always names who did it: with
 * nobody assigned, the caller names someone first. Saves the work package with
 * any edits the caller made to it, in the one notification.
 */
final class FinishWorkPackage
{
    public function handle(WorkPackage $workPackage): void
    {
        $this->guard($workPackage);

        $workPackage->update(['status' => WorkPackageStatus::DONE]);
        ProjectChanged::send($workPackage->sprint->project, $workPackage);
    }

    public function guard(WorkPackage $workPackage): void
    {
        if ($workPackage->assignee_id === null) {
            throw ValidationException::withMessages([
                'assignee_id' => 'A done work package names who did it: send assignee_id.',
            ]);
        }
    }
}
