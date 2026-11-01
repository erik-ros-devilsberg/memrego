<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\StoryComment;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Comment permissions. Seeing and adding comments follows project visibility and
 * is checked in the controller (any member may comment). Editing is the author's
 * alone — no admin bypass, so nobody can put words in someone else's mouth.
 * Deleting is the author's, or a moderator's: the project's product-owner or an
 * admin.
 */
class StoryCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function update(User $user, StoryComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, StoryComment $comment): bool
    {
        if ($user->is_admin || $comment->user_id === $user->id) {
            return true;
        }

        return $user->roleOn($comment->userStory->project) === ProjectRole::PRODUCT_OWNER;
    }
}
