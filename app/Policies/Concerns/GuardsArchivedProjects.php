<?php

namespace App\Policies\Concerns;

use App\Models\Milestone;
use App\Models\MilestoneComment;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapComment;
use App\Models\Sprint;
use App\Models\SprintComment;
use App\Models\StoryComment;
use App\Models\Submission;
use App\Models\SubmissionComment;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;

/**
 * The one archived guard: an archived project is read only. Every project-scoped
 * policy calls it first in `before()`, ahead of the admin bypass, so it holds
 * for admins too. Any ability that is not a read is refused when any of its
 * arguments belongs to an archived project (a request moved into one included).
 * Reactivating is the one write it lets through.
 */
trait GuardsArchivedProjects
{
    private const READS = ['viewAny', 'view', 'viewSprints', 'viewRoadmaps', 'viewMembers', 'viewTokens', 'reactivate'];

    /**
     * @param  array<mixed>  $arguments  a policy's variadic arguments (named ones have string keys)
     */
    private function writesToArchived(string $ability, array $arguments): bool
    {
        if (in_array($ability, self::READS, true)) {
            return false;
        }

        foreach ($arguments as $argument) {
            if ($this->projectOf($argument)?->isArchived()) {
                return true;
            }
        }

        return false;
    }

    private function projectOf(mixed $argument): ?Project
    {
        return match (true) {
            $argument instanceof Project => $argument,
            $argument instanceof UserStory, $argument instanceof Sprint,
            $argument instanceof Submission, $argument instanceof Roadmap => $argument->project,
            $argument instanceof Milestone => $argument->roadmap->project,
            $argument instanceof WorkPackage => $argument->sprint->project,
            $argument instanceof StoryComment => $argument->userStory->project,
            $argument instanceof SprintComment => $argument->sprint->project,
            $argument instanceof SubmissionComment => $argument->submission->project,
            $argument instanceof RoadmapComment => $argument->roadmap->project,
            $argument instanceof MilestoneComment => $argument->milestone->roadmap->project,
            $argument instanceof WorkPackageComment => $argument->workPackage->sprint->project,
            default => null,
        };
    }
}
