<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;

/**
 * Story permissions mirror the project's: you can see stories on a project you
 * can view, and write stories on a project you can update (`product-owner` membership).
 * Admins bypass everything via `before()`.
 */
class UserStoryPolicy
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

    public function view(User $user, UserStory $userStory): bool
    {
        return $this->membership($user, $userStory->project) !== null;
    }

    public function create(User $user, Project $project): bool
    {
        return $this->membership($user, $project) === 'product-owner';
    }

    public function update(User $user, UserStory $userStory): bool
    {
        return $this->membership($user, $userStory->project) === 'product-owner';
    }

    public function delete(User $user, UserStory $userStory): bool
    {
        return $this->membership($user, $userStory->project) === 'product-owner';
    }

    private function membership(User $user, Project $project): ?string
    {
        return $project->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
