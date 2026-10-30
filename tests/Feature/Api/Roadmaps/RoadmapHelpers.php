<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;

/**
 * Shared fixtures for the roadmap and milestone controller tests, split by action.
 */
trait RoadmapHelpers
{
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function member(string $role, ?Project $project = null): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        ($project ?? $this->project)->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function outsider(): User
    {
        return User::factory()->create(['is_admin' => false]);
    }

    private function roadmap(array $attributes = [], ?Project $project = null): Roadmap
    {
        return Roadmap::factory()->for($project ?? $this->project)->create($attributes);
    }

    private function milestone(Roadmap $roadmap, array $attributes = []): Milestone
    {
        return Milestone::factory()->for($roadmap)->create($attributes);
    }

    /**
     * @return array<string, mixed>
     */
    private function at(?Roadmap $roadmap = null, ?Milestone $milestone = null): array
    {
        return array_filter([
            'project' => $this->project->slug,
            'roadmap' => $roadmap?->id,
            'milestone' => $milestone?->id,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writers(): array
    {
        return ['product-owner' => ['product-owner'], 'developer' => ['developer']];
    }
}
