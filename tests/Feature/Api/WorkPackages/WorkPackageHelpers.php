<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\User;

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

    private function sprint(Project $project): Sprint
    {
        return Sprint::factory()->create(['project_id' => $project->id]);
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
        return $user->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
    }
}
