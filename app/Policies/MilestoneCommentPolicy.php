<?php

namespace App\Policies;

use App\Models\MilestoneComment;
use App\Models\ProjectRole;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * As RoadmapCommentPolicy, for a comment on a milestone.
 */
class MilestoneCommentPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        return $this->writesToArchived($ability, $arguments) ? false : null;
    }

    public function update(User $user, MilestoneComment $comment): bool
    {
        return $comment->user_id !== null && $comment->user_id === $user->id;
    }

    public function delete(User $user, MilestoneComment $comment): bool
    {
        if ($user->is_admin || $comment->user_id === $user->id) {
            return true;
        }

        return $user->roleOn($comment->milestone->roadmap->project) === ProjectRole::PRODUCT_OWNER;
    }
}
