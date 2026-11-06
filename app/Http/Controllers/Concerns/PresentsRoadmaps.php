<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Resources\RoadmapResource;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\Request;

/**
 * Shared by the roadmap, milestone and roadmap comment controllers: the 404 for
 * a project the viewer does not see, and the roadmap row every write answers.
 */
trait PresentsRoadmaps
{
    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('viewRoadmaps', [Roadmap::class, $project])) {
            abort(404);
        }
    }

    /**
     * The roadmap row, freshly hydrated, with its project bound so the `can`
     * checks never load it again.
     *
     * @return array<string, mixed>
     */
    private function roadmapRow(Request $request, Roadmap $roadmap, Project $project): array
    {
        $roadmap->setRelation('project', $project)->loadRow();

        return (new RoadmapResource($roadmap))->resolve($request);
    }
}
