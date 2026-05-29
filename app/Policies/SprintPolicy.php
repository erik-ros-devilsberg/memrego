<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;

/**
 * Sprint permissions mirror the project's: view a sprint on a project you can
 * view, write sprints on a project you can update (`team` membership). Admins
 * bypass everything via `before()`.
 *
 * The one extra rule: only humans approve. An agent may shape and edit a sprint
 * but cannot transition it to `approved` — that gate stays with a person.
 */
class SprintPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->is_admin ? true : null;
    }

    public function viewAny(User $user): bool
    {
        // Index is project-scoped and authorised against the project in the controller.
        return true;
    }

    public function view(User $user, Sprint $sprint): bool
    {
        return $this->membership($user, $sprint->project) !== null;
    }

    public function create(User $user, Project $project): bool
    {
        return $this->membership($user, $project) === 'team';
    }

    public function update(User $user, Sprint $sprint): bool
    {
        return $this->membership($user, $sprint->project) === 'team';
    }

    public function delete(User $user, Sprint $sprint): bool
    {
        return $this->membership($user, $sprint->project) === 'team';
    }

    public function approve(User $user, Sprint $sprint): bool
    {
        // Agents never approve, even with team membership.
        return ! $user->is_agent && $this->membership($user, $sprint->project) === 'team';
    }

    private function membership(User $user, Project $project): ?string
    {
        return $project->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
