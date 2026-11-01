<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\SubmissionComment;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Request comment permissions, the same as on stories. Seeing and adding
 * follows the request's visibility and is checked in the controller (any
 * member may comment). Editing is the author's alone, with no admin bypass.
 * Deleting is the author's, or a moderator's: the project's product owner or
 * an admin.
 */
class SubmissionCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function update(User $user, SubmissionComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, SubmissionComment $comment): bool
    {
        if ($user->is_admin || $comment->user_id === $user->id) {
            return true;
        }

        return $user->roleOn($comment->submission->project) === ProjectRole::PRODUCT_OWNER;
    }
}
