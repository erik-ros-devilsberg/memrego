<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\WorkPackage;
use App\Support\AgentToken;

/**
 * Shared fixtures for the sprint-work package controller tests, split by action.
 */
trait WorkPackageHelpers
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

    // Running, so its work can be taken (RunningSprintTest covers the others).
    private function sprint(Project $project): Sprint
    {
        return Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
    }

    private function workPackage(Sprint $sprint, array $attributes = []): WorkPackage
    {
        return WorkPackage::factory()->create(['sprint_id' => $sprint->id] + $attributes);
    }

    /**
     * @return array<string, string|int>
     */
    private function params(Project $project, Sprint $sprint, ?WorkPackage $workPackage = null): array
    {
        return array_filter([
            'project' => $project->slug,
            'sprint' => $sprint->slug,
            'workPackage' => $workPackage?->id,
        ]);
    }

    private function bearer(User $user, Project $project): string
    {
        return AgentToken::mint($user, 'agent', [$project])->plainTextToken;
    }
}
