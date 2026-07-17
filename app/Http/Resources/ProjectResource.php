<?php

namespace App\Http\Resources;

use App\Models\Project;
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'can' => [
                'update' => (bool) $request->user()?->can('update', $this->resource),
            ],
        ];
    }
}
