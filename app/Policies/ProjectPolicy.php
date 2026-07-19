<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectRole;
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

    // --- Membership management (project authorisation tab) ---

    /**
     * Who may see the member roster: any member (they get a read-only view).
     */
    public function viewMembers(User $user, Project $project): bool
    {
        return $this->membership($user, $project) !== null;
    }

    /**
     * Who may mutate membership at all (add members, and the gate behind the
     * editable tab): the product-owner runs their own team. Admins bypass.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $this->membership($user, $project) === ProjectRole::PRODUCT_OWNER;
    }

    /**
     * Whether the actor may act on a specific existing member (change role or
     * remove). A product-owner manages developers and stakeholders but never
     * another product-owner; admins bypass.
     */
    public function manageMember(User $user, Project $project, User $target): bool
    {
        return $this->manageMembers($user, $project)
            && $this->membership($target, $project) !== ProjectRole::PRODUCT_OWNER;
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
        return $this->membership($user, $project) !== null;
    }

    /**
     * Who may mint a token scoped to this project: any member. The token's reach
     * equals the creator's live role, so there is no elevation to guard against.
     */
    public function createToken(User $user, Project $project): bool
    {
        return $this->membership($user, $project) !== null;
    }

    /**
     * Who may see every token on the project and revoke any of them: the
     * product-owner (admins bypass). Others are confined to their own tokens.
     */
    public function manageProjectTokens(User $user, Project $project): bool
    {
        return $this->membership($user, $project) === ProjectRole::PRODUCT_OWNER;
    }

    private function membership(User $user, Project $project): ?string
    {
        return $project->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
