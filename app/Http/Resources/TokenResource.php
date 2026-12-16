<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An agent token: its human owner, what it is for, when it expires and was last
 * used, and what the viewer `can` do with it. On a project's list it carries the
 * token's setting on that project; on its owner's own list every project it is
 * on, each with its setting. The plaintext value is never here: the controller
 * adds it once, only in the create response.
 *
 * @mixin PersonalAccessToken
 */
class TokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Project|null $project */
        $project = $request->route('project');
        $actor = $request->user();
        // An archived project is read only, its token list included; the owner's
        // own list still renames and revokes.
        $readOnly = $project?->isArchived() ?? false;

        // Tokens are only ever issued to users.
        /** @var User|null $owner */
        $owner = $this->tokenable;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'owner' => [
                'id' => $owner?->id,
                'name' => $owner?->name,
                'email' => $owner?->email,
            ],
            'created_at' => $this->created_at,
            'expires_at' => $this->expires_at,
            'last_used_at' => $this->last_used_at,
            ...($project === null ? ['projects' => $this->resource->getAttribute('projects')] : [
                'human_sends_to_review' => (bool) ($this->resource->getAttributes()['human_sends_to_review']
                    ?? TokenScope::humanSendsToReview($this->resource, $project)),
            ]),
            'can' => [
                'rename' => ! $readOnly && $actor?->can('rename', $this->resource),
                'revoke' => ! $readOnly && $actor?->can('revoke', $this->resource),
                ...($project === null ? [] : [
                    'remove' => (bool) $actor?->can('removeToken', [$project, $this->resource]),
                    'configure' => (bool) $actor?->can('configureToken', [$project, $this->resource]),
                ]),
            ],
        ];
    }
}
