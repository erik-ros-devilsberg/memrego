<?php

namespace App\Actions\WorkPackages;

use App\Actions\WorkPackages\Concerns\TakesWork;
use App\Models\ProjectRole;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Validation\ValidationException;

/**
 * Someone takes the work package: a claim (the caller's own) or a hand-over (to
 * someone else). Only a developer or product owner of the project holds work,
 * and only from a running sprint. A change of person resets it to `open`;
 * claiming for the one who holds it changes nothing. A done work package
 * stays done: a new assignee there is a correction, which the caller allows
 * only for a product owner.
 */
final class ClaimWorkPackage
{
    use TakesWork;

    public function handle(WorkPackage $workPackage, User $to): WorkPackage
    {
        $role = $to->roleOn($workPackage->sprint->project);
        if ($role !== ProjectRole::PRODUCT_OWNER && $role !== ProjectRole::DEVELOPER) {
            throw ValidationException::withMessages([
                'user_id' => 'Only a developer or product-owner of this project can be assigned. An admin needs one of those roles on the project too.',
            ]);
        }
        if ($to->id === $workPackage->assignee_id) {
            return $workPackage;
        }
        $this->refuseUnlessRunning($workPackage, 'user_id');

        $done = $workPackage->status === WorkPackageStatus::DONE;

        return $this->setAssignee($workPackage, $to, $done ? WorkPackageStatus::DONE : WorkPackageStatus::OPEN);
    }
}
