<?php

namespace App\Actions\WorkPackages;

use App\Actions\WorkPackages\Concerns\TakesWork;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Validation\ValidationException;

/**
 * The work package is handed back: nobody holds it and it is `open` again,
 * whatever the sprint's status. A done work package keeps who did it, so it is
 * never released.
 */
final class ReleaseWorkPackage
{
    use TakesWork;

    public function handle(WorkPackage $workPackage): WorkPackage
    {
        if ($workPackage->status === WorkPackageStatus::DONE) {
            throw ValidationException::withMessages([
                'user_id' => 'A done work package keeps who did it. Only a product owner corrects its assignee.',
            ]);
        }
        if ($workPackage->assignee_id === null) {
            return $workPackage;
        }

        return $this->setAssignee($workPackage, null, WorkPackageStatus::OPEN);
    }
}
