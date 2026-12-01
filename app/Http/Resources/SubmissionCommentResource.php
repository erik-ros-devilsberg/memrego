<?php

namespace App\Http\Resources;

use App\Models\SubmissionComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The read shape of a request comment. `author` is null once the author's account
 * is gone. The `can` block tells the SPA which inline controls (edit, delete) to
 * offer this viewer, straight from the policy.
 *
 * @mixin SubmissionComment
 */
class SubmissionCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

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
            'updated_at' => $this->updated_at,
            'edited_at' => $this->edited_at,
            'edited' => $this->isEdited(),
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
            ],
        ];
    }
}
