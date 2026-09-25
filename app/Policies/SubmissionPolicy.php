<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Submission;
use App\Models\User;

/**
 * Intake submission permissions.
 *
 * Deliberately permissive on the way in: any member of a project may file a
 * submission. Reading is scoped — the product owner sees the whole intake queue,
 * everyone else sees only what they submitted. Editing is limited to a `new`
 * submission by its author (or the product owner). Admins bypass via `before()`.
 */
class SubmissionPolicy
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

    public function view(User $user, Submission $submission): bool
    {
        $role = $this->membership($user, $submission->project);

        if ($role === null) {
            return false; // not a member of the project
        }

        // Product owner sees every submission; everyone else only their own.
        return $role === 'product-owner' || $submission->user_id === $user->id;
    }

    public function create(User $user, Project $project): bool
    {
        return $this->membership($user, $project) !== null;
    }

    public function update(User $user, Submission $submission): bool
    {
        if (! $submission->isNew()) {
            return false; // a triaged submission is read-only
        }

        $role = $this->membership($user, $submission->project);

        return $submission->user_id === $user->id || $role === 'product-owner';
    }

    /**
     * Pointing a submission at the user story that covers it. This is triage, so
     * it belongs to the product owner rather than the submitter — and unlike
     * `update` it deliberately survives triage: a submission promoted against the
     * wrong story has to stay correctable after the fact.
     */
    public function link(User $user, Submission $submission): bool
    {
        return $this->membership($user, $submission->project) === 'product-owner';
    }

    /**
     * Hard-deleting a submission is an agent-surface-only power (the human surface
     * has no destroy). It purges the intake queue, so it is reserved to the
     * product owner who owns that queue. Admins bypass via `before()`.
     */
    public function delete(User $user, Submission $submission): bool
    {
        return $this->membership($user, $submission->project) === 'product-owner';
    }

    private function membership(User $user, Project $project): ?string
    {
        return $project->users()
            ->where('users.id', $user->id)
            ->value('project_user.role');
    }
}
