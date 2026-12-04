<?php

namespace App\Http\Resources\Agent;

use App\Models\UserStory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The agent's story row: the story's own fields, listed one by one.
 *
 * @mixin UserStory
 */
class StoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'acceptance_criteria' => $this->acceptance_criteria ?? [],
            'status' => $this->status,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
