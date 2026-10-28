<?php

namespace App\Http\Resources;

use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The sprint row: one shape on every human surface that returns a sprint
 * (index, show, every write), so the SPA's store replaces a row with any
 * response. Built from the attributes only, so no loaded relation leaks in
 * (`closed_by` stays the id). Its stories are named by id with their close
 * outcome; the stories themselves come from the stories store (show and the
 * writes answer them next to the row).
 *
 * Hydrate with {@see Sprint::scopeWithRow()} / loadRow(); the names, counts
 * and stories default to null, zero and [] when they are not loaded.
 *
 * @mixin Sprint
 */
class SprintResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $sprint = $this->resource;

        return $sprint->attributesToArray() + [
            'shaped_by_name' => $sprint->relationLoaded('shapedBy') ? $sprint->shapedBy?->name : null,
            'closed_by_name' => $sprint->relationLoaded('closedBy') ? $sprint->closedBy?->name : null,
            'stories_count' => (int) ($sprint->stories_count ?? 0),
            'work_packages_count' => (int) ($sprint->work_packages_count ?? 0),
            'work_packages_done_count' => (int) ($sprint->work_packages_done_count ?? 0),
            'work_packages_in_progress_count' => (int) ($sprint->work_packages_in_progress_count ?? 0),
            'stories' => $sprint->relationLoaded('stories')
                ? $sprint->stories->map(fn ($story) => ['id' => $story->id, 'outcome' => $story->pivot->outcome])->values()->all()
                : [],
            'can' => [
                'update' => (bool) $user?->can('update', $sprint),
                'approve' => (bool) $user?->can('approve', $sprint),
                'close' => (bool) $user?->can('close', $sprint),
                // The cancel endpoint is gated by `update`.
                'cancel' => (bool) $user?->can('update', $sprint),
            ],
        ];
    }
}
