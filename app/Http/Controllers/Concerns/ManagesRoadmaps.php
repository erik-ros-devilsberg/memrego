<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The roadmap and milestone writes, shared by the human and agent controllers
 * so both surfaces write them the same way: each authorises, writes and tells
 * the project. The caller checks the roadmaps are visible first and presents
 * the result in its own shape.
 */
trait ManagesRoadmaps
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function createRoadmap(User $actor, Project $project, array $data): Roadmap
    {
        $this->authorize('create', [Roadmap::class, $project]);

        $roadmap = $project->roadmaps()->create($data + ['created_by' => $actor->id]);
        ProjectChanged::send($project, $roadmap);

        return $roadmap;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateRoadmap(Project $project, Roadmap $roadmap, array $data): void
    {
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $roadmap->update($data);
        ProjectChanged::send($project, $roadmap);
    }

    /**
     * Its milestones go with it (the foreign key cascades).
     */
    protected function deleteRoadmap(Project $project, Roadmap $roadmap): void
    {
        $roadmap->setRelation('project', $project);
        $this->authorize('delete', $roadmap);

        $roadmap->delete();
        ProjectChanged::send($project, $roadmap);
    }

    /**
     * Appended after the roadmap's last milestone.
     *
     * @param  array<string, mixed>  $data
     */
    protected function addMilestone(Project $project, Roadmap $roadmap, array $data): Milestone
    {
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $milestone = $roadmap->milestones()->create($data + [
            'position' => (int) $roadmap->milestones()->max('position') + 1,
        ]);
        ProjectChanged::send($project, $milestone);

        return $milestone;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateMilestone(Project $project, Milestone $milestone, array $data): Roadmap
    {
        $roadmap = $this->writableRoadmapOf($project, $milestone);

        if (array_key_exists('reached', $data)) {
            $data['reached_at'] = $data['reached'] ? ($milestone->reached_at ?? now()) : null;
            unset($data['reached']);
        }
        $milestone->update($data);
        ProjectChanged::send($project, $milestone);

        return $roadmap;
    }

    protected function deleteMilestone(Project $project, Milestone $milestone): Roadmap
    {
        $roadmap = $this->writableRoadmapOf($project, $milestone);

        $milestone->delete();
        ProjectChanged::send($project, $milestone);

        return $roadmap;
    }

    /**
     * `$ids` is every milestone of the roadmap, each once, in the new order (422
     * otherwise). Only the milestones whose position moved are saved and told.
     *
     * @param  array<int, int|string>  $ids
     */
    protected function orderMilestones(Project $project, Roadmap $roadmap, array $ids): void
    {
        $roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        $milestones = $roadmap->milestones()->get()->keyBy('id');
        $sorted = array_map('intval', $ids);
        sort($sorted);
        $held = $milestones->keys()->sort()->values()->all();
        if ($sorted !== $held) {
            throw ValidationException::withMessages(['ids' => 'Send every milestone of the roadmap, each once.']);
        }

        $moved = DB::transaction(function () use ($ids, $milestones) {
            $moved = [];
            foreach (array_values($ids) as $index => $id) {
                /** @var Milestone $milestone */
                $milestone = $milestones[(int) $id];
                $milestone->position = $index + 1;
                if ($milestone->isDirty('position')) {
                    $milestone->save();
                    $moved[] = $milestone;
                }
            }

            return $moved;
        });
        ProjectChanged::send($project, $moved);
    }

    /**
     * The milestone's roadmap, its project bound, after checking its `update`.
     */
    private function writableRoadmapOf(Project $project, Milestone $milestone): Roadmap
    {
        $roadmap = $milestone->roadmap->setRelation('project', $project);
        $this->authorize('update', $roadmap);

        return $roadmap;
    }
}
