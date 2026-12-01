<?php

namespace App\Http\Resources;

use App\Models\WorkPackageComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a work package comment on the human surface. `author` is
 * null once the author's account is gone; `can.delete` comes from the policy.
 *
 * @mixin WorkPackageComment
 */
class WorkPackageCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null,
            // The agent, by its token's name, when an agent wrote it.
            'agent' => $this->agent_name,
            'created_at' => $this->created_at,
            'can' => [
                'delete' => (bool) $request->user()?->can('delete', $this->resource),
            ],
        ];
    }
}
