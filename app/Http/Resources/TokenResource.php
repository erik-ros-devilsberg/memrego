<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A project-scoped agent token as shown in the agent-tokens tab: the human
 * owner, the description, and a `can.revoke` hint. The plaintext value is never
 * here — the controller adds it once, only in the create response.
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
        $project = $request->route('project');
        $actor = $request->user();

        // The owner may revoke their own token; a product-owner/admin may revoke any.
        $isOwner = $this->tokenable_type === User::class && $this->tokenable_id === $actor?->id;
        $canRevoke = $isOwner || (bool) $actor?->can('manageProjectTokens', $project);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'owner' => [
                'id' => $this->tokenable?->id,
                'name' => $this->tokenable?->name,
                'email' => $this->tokenable?->email,
            ],
            'created_at' => $this->created_at,
            'last_used_at' => $this->last_used_at,
            'can' => [
                'revoke' => $canRevoke,
            ],
        ];
    }
}
