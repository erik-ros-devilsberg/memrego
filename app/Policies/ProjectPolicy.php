<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;
use Laravel\Sanctum\PersonalAccessToken;

class ProjectPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        if ($this->writesToArchived($ability, $arguments)) {
            return false;
        }

        // System admins (`is_admin = true`) bypass all per-project checks, except
        // linking and configuring a token: those stay its owner's alone.
        return $user->is_admin && ! in_array($ability, ['linkToken', 'configureToken'], true) ? true : null;
    }

    public function viewAny(User $user): bool
    {
        // Anyone authenticated can call the index; the controller scopes to their projects.
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    public function create(User $user): bool
    {
        return false; // Only admins create; handled by `before()`.
    }

    public function update(User $user, Project $project): bool
    {
        return $user->roleOn($project) === 'product-owner';
    }

    /**
     * The Definition of Done belongs to the whole Scrum Team: product owners and
     * developers edit it, stakeholders read it. Every other setting stays `update`.
     */
    public function editDefinitionOfDone(User $user, Project $project): bool
    {
        return in_array($user->roleOn($project), [ProjectRole::PRODUCT_OWNER, ProjectRole::DEVELOPER], true);
    }

    public function delete(User $user, Project $project): bool
    {
        return false; // Only admins archive; handled by `before()`.
    }

    /**
     * Setting an archived project back to active: the one write an archived
     * project takes. The product owner's call, as any setting; admins bypass.
     */
    public function reactivate(User $user, Project $project): bool
    {
        return $user->roleOn($project) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * Commenting on the project's stories, requests, roadmaps and milestones:
     * any member (the dashboard's comment box follows it).
     */
    public function comment(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    /**
     * Clearing the project's chat for everyone, for good: the product owner's
     * call; admins bypass.
     */
    public function clearChat(User $user, Project $project): bool
    {
        return $user->roleOn($project) === ProjectRole::PRODUCT_OWNER;
    }

    // --- Membership management (project authorisation tab) ---

    /**
     * Who may see the member roster: any member (they get a read-only view).
     */
    public function viewMembers(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    /**
     * Who may mutate membership at all (add members, and the gate behind the
     * editable tab): the product-owner runs their own team. Admins bypass.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $user->roleOn($project) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * Whether the actor may act on a specific existing member (change role or
     * remove). A product-owner manages developers and stakeholders but never
     * another product-owner; admins bypass.
     */
    public function manageMember(User $user, Project $project, User $target): bool
    {
        return $this->manageMembers($user, $project)
            && $this->targetRole($target, $project) !== ProjectRole::PRODUCT_OWNER;
    }

    /**
     * The target member's role on this project. On the members roster each row
     * already carries its role in `pivot` (loaded via this project's `users()`),
     * so use that rather than loading every member's memberships; otherwise fall
     * back to the shared lookup.
     */
    private function targetRole(User $target, Project $project): ?string
    {
        if ($target->relationLoaded('pivot') && (int) $target->pivot->project_id === $project->id) {
            return $target->pivot->role;
        }

        return $target->roleOn($project);
    }

    /**
     * Whether the actor may assign the given role. A product-owner may assign
     * only the non-owner roles, so granting product-owner is 403 for them;
     * admins may assign any role.
     */
    public function assignRole(User $user, Project $project, string $role): bool
    {
        return in_array($role, ProjectRole::assignableBy($user, $project), true);
    }

    // --- Agent token management (project agent-tokens tab) ---

    /**
     * Who may see the token list: any member (developers/stakeholders see only
     * their own tokens — the controller scopes the rows; owners/admins see all).
     */
    public function viewTokens(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    /**
     * Who may have a token on this project, new or linked: any member. The token's reach
     * equals the creator's live role, so there is no elevation to guard against.
     */
    public function createToken(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    /**
     * Who may see every token on the project and take any of them off it: the
     * product-owner (admins bypass). Others are confined to their own tokens.
     */
    public function manageProjectTokens(User $user, Project $project): bool
    {
        return $user->roleOn($project) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * Linking a token to the project: its owner alone, who can reach the project.
     */
    public function linkToken(User $user, Project $project, PersonalAccessToken $token): bool
    {
        return $this->ownsToken($user, $token) && ($user->is_admin || $user->roleOn($project) !== null);
    }

    /**
     * Taking a token off the project; it keeps its other projects. Its owner, or
     * whoever manages the project's tokens.
     */
    public function removeToken(User $user, Project $project, PersonalAccessToken $token): bool
    {
        return $this->ownsToken($user, $token) || $this->manageProjectTokens($user, $project);
    }

    /**
     * A token's settings on the project (who sends its sprints to review): its
     * owner alone.
     */
    public function configureToken(User $user, Project $project, PersonalAccessToken $token): bool
    {
        return $this->ownsToken($user, $token);
    }

    private function ownsToken(User $user, PersonalAccessToken $token): bool
    {
        return $token->tokenable_type === User::class && $token->tokenable_id === $user->id;
    }
}
