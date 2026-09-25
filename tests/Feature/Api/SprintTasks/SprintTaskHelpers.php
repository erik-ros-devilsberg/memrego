<?php

namespace Tests\Feature\Api\SprintTasks;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\User;

/**
 * Shared fixtures for the sprint-task controller tests, split by action.
 */
trait SprintTaskHelpers
{
    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function outsider(): User
    {
        return User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }

    private function sprint(Project $project): Sprint
    {
        return Sprint::factory()->create(['project_id' => $project->id]);
    }

    private function task(Sprint $sprint, array $attributes = []): SprintTask
    {
        return SprintTask::factory()->create(['sprint_id' => $sprint->id] + $attributes);
    }

    /**
     * @return array<string, string|int>
     */
    private function params(Project $project, Sprint $sprint, ?SprintTask $task = null): array
    {
        return array_filter([
            'project' => $project->slug,
            'sprint' => $sprint->slug,
            'task' => $task?->id,
        ]);
    }

    private function bearer(User $user, Project $project): string
    {
        return $user->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
    }
}
