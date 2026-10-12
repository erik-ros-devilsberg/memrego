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
 * everyone else sees only what they submitted. Editing the content belongs to the
 * author (or the product owner) at any status; triage belongs to the product
 * owner alone. Admins bypass via `before()`.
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
        $role = $user->roleOn($submission->project);

        if ($role === null) {
            return false; // not a member of the project
        }

        // Product owner sees every submission; everyone else only their own.
        return $role === 'product-owner' || $submission->user_id === $user->id;
    }

    public function create(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    /**
     * Editing the content (type, title, body). Deliberately not frozen by triage:
     * a request stays correctable after it is promoted or declined.
     */
    public function update(User $user, Submission $submission): bool
    {
        $role = $user->roleOn($submission->project);

        return $submission->user_id === $user->id || $role === 'product-owner';
    }

    /**
     * Triage: the status (promote, decline, back to new) and the covering user
     * story. It belongs to the product owner rather than the submitter, and like
     * `update` it works at any status, so a mis-triaged request stays correctable.
     */
    public function triage(User $user, Submission $submission): bool
    {
        return $user->roleOn($submission->project) === 'product-owner';
    }

    /**
     * Hard-deleting a submission is an agent-surface-only power (the human surface
     * has no destroy). It purges the intake queue, so it is reserved to the
     * product owner who owns that queue. Admins bypass via `before()`.
     */
    public function delete(User $user, Submission $submission): bool
    {
        return $user->roleOn($submission->project) === 'product-owner';
    }

    /**
     * Clearing requests in bulk from the dashboard (a batch is done): the
     * product owner's call, like a single delete. Admins bypass via `before()`.
     */
    public function deleteMany(User $user, Project $project): bool
    {
        return $user->roleOn($project) === 'product-owner';
    }
}
