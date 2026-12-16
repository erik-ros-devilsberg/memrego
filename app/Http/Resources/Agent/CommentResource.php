<?php

namespace App\Http\Resources\Agent;

use App\Models\SprintComment;
use App\Models\StoryComment;
use App\Models\SubmissionComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A story's, a request's or a sprint's comment as an agent reads it: no `can` block.
 *
 * @mixin StoryComment|SubmissionComment|SprintComment
 */
class CommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author === null ? null : ['id' => $this->author->id, 'name' => $this->author->name],
            'agent' => $this->agent_name,
            'created_at' => $this->created_at,
            'edited' => $this->resource->isEdited(),
        ];
    }
}
