<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Roadmap;
use App\Models\User;
use App\Policies\Concerns\GuardsArchivedProjects;

/**
 * Every member reads roadmaps and comments on them (stakeholders follow where
 * the project is going); product owners and developers write them and their
 * milestones; only a product owner marks one chosen. Admins bypass everything
 * via `before()`.
 */
class RoadmapPolicy
{
    use GuardsArchivedProjects;

    public function before(User $user, string $ability, mixed ...$arguments): ?bool
    {
        if ($this->writesToArchived($ability, $arguments)) {
            return false;
        }

        return $user->is_admin ? true : null;
    }

    public function view(User $user, Roadmap $roadmap): bool
    {
        return $this->viewRoadmaps($user, $roadmap->project);
    }

    public function viewRoadmaps(User $user, Project $project): bool
    {
        return $user->roleOn($project) !== null;
    }

    public function create(User $user, Project $project): bool
    {
        return in_array($user->roleOn($project), [ProjectRole::PRODUCT_OWNER, ProjectRole::DEVELOPER], true);
    }

    /** Also covers its milestones. */
    public function update(User $user, Roadmap $roadmap): bool
    {
        return $this->create($user, $roadmap->project);
    }

    public function delete(User $user, Roadmap $roadmap): bool
    {
        return $this->create($user, $roadmap->project);
    }

    /** Mark it the project's chosen roadmap, or unmark it. */
    public function choose(User $user, Roadmap $roadmap): bool
    {
        return $user->roleOn($roadmap->project) === ProjectRole::PRODUCT_OWNER;
    }
}
