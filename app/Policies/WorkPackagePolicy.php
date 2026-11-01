<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Work package permissions. Any member reads; product-owners and developers create and
 * edit; product-owners delete. Assignment: a product-owner assigns anyone; a
 * developer claims an unassigned work package for themselves, and hands over or releases
 * a work package assigned to them. Status: the work package's assignee or a product-owner.
 * A done work package keeps who did it; only a product-owner reassigns it. Comments:
 * product-owners and developers add them.
 * Admins bypass everything via `before()`. Who may *be* an assignee is a
 * validation rule in the controller (developer or product-owner), not a policy.
 */
class WorkPackagePolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        if ($this->writesToArchived($ability, $arguments)) {
            return false;
        }

        return $user->is_admin ? true : null;
    }

    public function view(User $user, WorkPackage $workPackage): bool
    {
        return $this->role($user, $workPackage) !== null;
    }

    public function create(User $user, Sprint $sprint): bool
    {
        return $this->isWriter($user->roleOn($sprint->project));
    }

    public function update(User $user, WorkPackage $workPackage): bool
    {
        return $this->isWriter($this->role($user, $workPackage));
    }

    public function delete(User $user, WorkPackage $workPackage): bool
    {
        return $this->role($user, $workPackage) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * May the user set this work package's assignee to $target (null = unassign)?
     */
    public function assign(User $user, WorkPackage $workPackage, ?User $target): bool
    {
        $role = $this->role($user, $workPackage);

        if ($role === ProjectRole::PRODUCT_OWNER) {
            return true;
        }

        if ($role !== ProjectRole::DEVELOPER) {
            return false;
        }

        // Hand over or release their own work package.
        if ($workPackage->assignee_id === $user->id) {
            return true;
        }

        // Claim an unassigned work package — for themselves only.
        return $workPackage->assignee_id === null && $target?->id === $user->id;
    }

    /**
     * May the user correct who did a done work package? It stays done.
     */
    public function reassign(User $user, WorkPackage $workPackage): bool
    {
        return $this->role($user, $workPackage) === ProjectRole::PRODUCT_OWNER;
    }

    public function comment(User $user, WorkPackage $workPackage): bool
    {
        return $this->isWriter($this->role($user, $workPackage));
    }

    public function changeStatus(User $user, WorkPackage $workPackage): bool
    {
        $role = $this->role($user, $workPackage);

        if ($role === ProjectRole::PRODUCT_OWNER) {
            return true;
        }

        // The assignee, as long as they are still a working member of the project.
        return $this->isWriter($role) && $workPackage->assignee_id === $user->id;
    }

    private function role(User $user, WorkPackage $workPackage): ?string
    {
        return $user->roleOn($workPackage->sprint->project);
    }

    private function isWriter(?string $role): bool
    {
        return $role === ProjectRole::PRODUCT_OWNER || $role === ProjectRole::DEVELOPER;
    }
}
