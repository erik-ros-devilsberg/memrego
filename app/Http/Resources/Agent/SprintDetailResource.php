<?php

namespace App\Http\Resources\Agent;

use App\Models\Sprint;
use App\Models\WorkPackage;
use Illuminate\Http\Request;

/**
 * One sprint read by an agent: its row with its stories, its work packages as
 * one-line references (the agent reads a sprint often, so the answer must not
 * grow with the item bodies; a work package's text lives on its own resource)
 * and the project's Definition of Done.
 *
 * @mixin Sprint
 */
class SprintDetailResource extends SprintResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('stories', 'project');

        return parent::toArray($request) + [
            'work_packages' => $this->resource->workPackages()->with(['story', 'repository'])->orderBy('position')->get()
                ->map(fn (WorkPackage $workPackage) => [
                    'id' => $workPackage->id,
                    'title' => $workPackage->title,
                    'status' => $workPackage->status,
                    'assignee_id' => $workPackage->assignee_id,
                    'story' => $workPackage->story?->slug,
                    'repository' => $workPackage->repository?->name,
                ])->values()->all(),
            'comment_count' => $this->resource->comments()->count(),
            'definition_of_done' => $this->resource->project->definition_of_done ?? [],
        ];
    }
}
