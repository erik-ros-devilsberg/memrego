<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\User;
use App\Models\WorkPackageComment;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Work package comment permissions. Reading and adding follow the work package
 * (WorkPackagePolicy). Nobody edits a comment. Deleting is the author's, or a
 * moderator's: the project's product-owner or an admin.
 */
class WorkPackageCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function delete(User $user, WorkPackageComment $comment): bool
    {
        if ($user->is_admin || ($comment->user_id !== null && $comment->user_id === $user->id)) {
            return true;
        }

        return $user->roleOn($comment->workPackage->sprint->project) === ProjectRole::PRODUCT_OWNER;
    }
}
