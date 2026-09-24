<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\User;

/**
 * Task permissions. Any member reads; product-owners and developers create and
 * edit; product-owners delete. Assignment: a product-owner assigns anyone; a
 * developer claims an unassigned task for themselves, and hands over or releases
 * a task assigned to them. Status: the task's assignee or a product-owner.
 * Admins bypass everything via `before()`. Who may *be* an assignee is a
 * validation rule in the controller (developer or product-owner), not a policy.
 */
class SprintTaskPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->is_admin ? true : null;
    }

    public function view(User $user, SprintTask $task): bool
    {
        return $this->role($user, $task) !== null;
    }

    public function create(User $user, Sprint $sprint): bool
    {
        return $this->isWriter($user->roleOn($sprint->project));
    }

    public function update(User $user, SprintTask $task): bool
    {
        return $this->isWriter($this->role($user, $task));
    }

    public function delete(User $user, SprintTask $task): bool
    {
        return $this->role($user, $task) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * May the user set this task's assignee to $target (null = unassign)?
     */
    public function assign(User $user, SprintTask $task, ?User $target): bool
    {
        $role = $this->role($user, $task);

        if ($role === ProjectRole::PRODUCT_OWNER) {
            return true;
        }

        if ($role !== ProjectRole::DEVELOPER) {
            return false;
        }

        // Hand over or release their own task.
        if ($task->assignee_id === $user->id) {
            return true;
        }

        // Claim an unassigned task — for themselves only.
        return $task->assignee_id === null && $target?->id === $user->id;
    }

    public function changeStatus(User $user, SprintTask $task): bool
    {
        $role = $this->role($user, $task);

        if ($role === ProjectRole::PRODUCT_OWNER) {
            return true;
        }

        // The assignee, as long as they are still a working member of the project.
        return $this->isWriter($role) && $task->assignee_id === $user->id;
    }

    private function role(User $user, SprintTask $task): ?string
    {
        return $user->roleOn($task->sprint->project);
    }

    private function isWriter(?string $role): bool
    {
        return $role === ProjectRole::PRODUCT_OWNER || $role === ProjectRole::DEVELOPER;
    }
}
