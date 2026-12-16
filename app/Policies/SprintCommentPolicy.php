<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\SprintComment;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Sprint comment permissions. Seeing and adding follow SprintPolicy::viewSprints,
 * checked in ManagesSprintComments. Editing is the author's
 * alone — no admin bypass, so nobody can put words in someone else's mouth.
 * Deleting is the author's, or a moderator's: the project's product-owner or an
 * admin.
 */
class SprintCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function update(User $user, SprintComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, SprintComment $comment): bool
    {
        if ($user->is_admin || $comment->user_id === $user->id) {
            return true;
        }

        return $user->roleOn($comment->sprint->project) === ProjectRole::PRODUCT_OWNER;
    }
}
