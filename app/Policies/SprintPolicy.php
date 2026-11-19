<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Product owners and developers view sprints (stakeholders do not); product
 * owners write them.
 * Admins bypass everything via `before()`.
 *
 * A `developer` executes work: it may update a sprint (progress/report — the same
 * surface an agent uses) but cannot create, delete, or approve one.
 *
 * The one extra rule: only humans approve and close. An agent is a personal
 * access token, so a request authenticated by such a token cannot approve
 * (start) or close a sprint — those gates stay with a human at the dashboard.
 */
class SprintPolicy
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

    public function view(User $user, Sprint $sprint): bool
    {
        return $this->viewSprints($user, $sprint->project);
    }

    /**
     * Sprints and their work packages are the team's: product owners and
     * developers see them; a stakeholder follows the outcome through request and
     * story status only, so the API gives them no sprint anywhere. Admins
     * bypass via `before()`.
     */
    public function viewSprints(User $user, Project $project): bool
    {
        return in_array($user->roleOn($project), ['product-owner', 'developer'], true);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->roleOn($project) === 'product-owner';
    }

    public function update(User $user, Sprint $sprint): bool
    {
        // Product owners own sprints; developers may update progress on them.
        $role = $user->roleOn($sprint->project);

        return $role === 'product-owner' || $role === 'developer';
    }

    public function delete(User $user, Sprint $sprint): bool
    {
        return $user->roleOn($sprint->project) === 'product-owner';
    }

    /**
     * Cancelling ends the sprint and sends its stories back: a product owner's
     * call, on either surface (the cancel endpoint, or a write to `cancelled`).
     * A developer may update the sprint but not cancel it.
     */
    public function cancel(User $user, Sprint $sprint): bool
    {
        return $user->roleOn($sprint->project) === 'product-owner';
    }

    public function approve(User $user, Sprint $sprint): bool
    {
        // Only humans approve. A request carrying a personal access token is an
        // agent and is refused, even with product-owner membership. Session
        // (dashboard) auth carries no such token.
        if ($user->currentAccessToken() instanceof PersonalAccessToken) {
            return false;
        }

        return $user->roleOn($sprint->project) === 'product-owner';
    }

    /**
     * Closing a sprint (-> `done`), where the product owner decides what happens
     * to its unfinished stories. The same human-only gate as approve: a personal
     * access token is an agent and is refused.
     */
    public function close(User $user, Sprint $sprint): bool
    {
        if ($user->currentAccessToken() instanceof PersonalAccessToken) {
            return false;
        }

        return $user->roleOn($sprint->project) === 'product-owner';
    }
}
