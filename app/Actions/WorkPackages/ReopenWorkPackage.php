<?php

namespace App\Actions\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;

/**
 * The work package is `open` again (Reopen a done one, or stop one in
 * progress); its assignee stays. Saves the work package with any edits the
 * caller made to it, in the one notification.
 */
final class ReopenWorkPackage
{
    public function handle(WorkPackage $workPackage): void
    {
        $workPackage->update(['status' => WorkPackageStatus::OPEN]);
        ProjectChanged::send($workPackage->sprint->project, $workPackage);
    }
}
