<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // System admins (`is_admin = true`) bypass all per-project checks.
        return $user->is_admin ? true : null;
    }

    public function viewAny(User $user): bool
    {
        // Anyone authenticated can call the index; the controller scopes to their projects.
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $this->membership($user, $project) !== null;
    }

    public function create(User $user): bool
    {
        return false; // Only admins create; handled by `before()`.
    }

    public function update(User $user, Project $project): bool
    {
        return $this->membership($user, $project) === 'product-owner';
    }

    public function delete(User $user, Project $project): bool
    {
        return false; // Only admins archive; handled by `before()`.
    }

    private function membership(User $user, Project $project): ?string
    {
        return $project->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
