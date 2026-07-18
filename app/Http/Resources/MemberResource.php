<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project member: a user plus their pivot role, with `can` hints so the SPA
 * offers only the controls the acting user may use on that member.
 *
 * Expects the underlying User to have been loaded through the project's
 * `users()` relation so `pivot.role` is present, and the request's `{project}`
 * route binding to be the project in question.
 *
 * @mixin User
 */
class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $project = $request->route('project');
        $actor = $request->user();

        // Both controls share one permission — whether the actor may act on
        // this member at all. The last-owner guard is a separate 422 at write time.
        $canManage = $project instanceof Project
            && (bool) $actor?->can('manageMember', [$project, $this->resource]);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->pivot->role,
            'can' => [
                'update' => $canManage,
                'remove' => $canManage,
            ],
        ];
    }
}
