<?php

namespace App\Policies;

use App\Models\ProjectRole;
use App\Models\RoadmapComment;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * As StoryCommentPolicy: reading and adding follow project visibility (checked
 * in the controller); editing is the author's alone, with no admin bypass;
 * deleting is the author's, the project's product owner's or an admin's.
 */
class RoadmapCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function update(User $user, RoadmapComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, RoadmapComment $comment): bool
    {
        if ($user->is_admin || $comment->user_id === $user->id) {
            return true;
        }

        return $user->roleOn($comment->roadmap->project) === ProjectRole::PRODUCT_OWNER;
    }
}
