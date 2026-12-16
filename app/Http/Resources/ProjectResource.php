<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\Repository;
use App\Models\Roadmap;
use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The explicit read shape of a project. Carries a `can` block so the SPA
 * renders read-only vs editable views from the policy rather than re-deriving
 * permissions, matching the convention used by the story resource. Hydrate
 * with {@see Project::scopeWithCounts()} / loadCounts(): `counts` and `work`
 * are the overview card's numbers, and every project read carries them so
 * the SPA's one row per project never loses them.
 *
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        // The viewer's own role on this project, so the SPA can show "why this is
        // read-only" context. An admin who is not a member reads as 'admin'.
        $role = $this->roleFor($user) ?? ($user?->is_admin ? 'admin' : null);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status,
            'goals' => $this->goals,
            'priorities' => $this->priorities,
            'definition_of_done' => $this->definition_of_done ?? [],
            'module_tags' => $this->module_tags ?? [],
            'repositories' => $this->repositories
                ->map(fn (Repository $repository) => $repository->only(['id', 'name', 'url']))
                ->values(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'role' => $role,
            'counts' => [
                'requests' => (int) ($this->active_requests_count ?? 0),
                'stories' => (int) ($this->active_stories_count ?? 0),
                'sprints' => (int) ($this->active_sprints_count ?? 0),
            ],
            'work' => [
                'total' => (int) ($this->work_total_count ?? 0),
                'done' => (int) ($this->work_done_count ?? 0),
                'in_progress' => (int) ($this->work_in_progress_count ?? 0),
            ],
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'edit_definition_of_done' => (bool) $user?->can('editDefinitionOfDone', $this->resource),
                // An archived project is read only: every flag above is false, and
                // reactivating it is the one change offered.
                'reactivate' => $this->resource->isArchived() && (bool) $user?->can('reactivate', $this->resource),
                // The comment box on its stories, requests, roadmaps and milestones.
                'comment' => (bool) $user?->can('comment', $this->resource),
                'clear_chat' => (bool) $user?->can('clearChat', $this->resource),
                // What the dashboard shows: a stakeholder sees no sprints, but reads the roadmaps.
                'view_sprints' => (bool) $user?->can('viewSprints', [Sprint::class, $this->resource]),
                'view_roadmaps' => (bool) $user?->can('viewRoadmaps', [Roadmap::class, $this->resource]),
            ],
        ];
    }
}
