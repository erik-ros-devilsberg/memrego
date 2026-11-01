<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Policies\Concerns\GuardsArchivedProjects;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Story permissions mirror the project's: you can see stories on a project you
 * can view, and write stories on a project you can update (`product-owner` membership).
 * Admins bypass everything via `before()`.
 */
class UserStoryPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        if ($this->writesToArchived($ability, $arguments)) {
            return false;
        }

        return $user->is_admin ? true : null;
    }

    public function viewAny(User $user): bool
    {
        // Index is project-scoped and authorised against the project in the controller.
        return true;
    }

    public function view(User $user, UserStory $userStory): bool
    {
        return $user->roleOn($userStory->project) !== null;
    }

    public function create(User $user, Project $project): bool
    {
        return $user->roleOn($project) === 'product-owner';
    }

    public function update(User $user, UserStory $userStory): bool
    {
        return $user->roleOn($userStory->project) === 'product-owner';
    }

    /**
     * Accepting a story (setting it done) is the product owner's call and
     * human-only: a request carrying a personal access token is an agent and is
     * refused, even with product-owner membership.
     */
    public function accept(User $user, UserStory $userStory): bool
    {
        if ($user->currentAccessToken() instanceof PersonalAccessToken) {
            return false;
        }

        return $user->roleOn($userStory->project) === 'product-owner';
    }

    public function delete(User $user, UserStory $userStory): bool
    {
        return $user->roleOn($userStory->project) === 'product-owner';
    }
}
