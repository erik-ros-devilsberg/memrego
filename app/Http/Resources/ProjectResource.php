<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The explicit read shape of a project. Carries a `can` block so the SPA
 * renders read-only vs editable views from the policy rather than re-deriving
 * permissions, matching the convention used by the story resource.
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
            'repo_url' => $this->repo_url,
            'config' => $this->config,
            'goals' => $this->goals,
            'priorities' => $this->priorities,
            'definition_of_done' => $this->definition_of_done ?? [],
            'module_tags' => $this->module_tags ?? [],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'role' => $role,
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                // What the dashboard shows: a stakeholder sees no sprints and no roadmaps.
                'view_sprints' => (bool) $user?->can('viewSprints', [Sprint::class, $this->resource]),
                'view_roadmaps' => (bool) $user && ($user->is_admin || $role !== 'stakeholder'),
            ],
        ];
    }
}
