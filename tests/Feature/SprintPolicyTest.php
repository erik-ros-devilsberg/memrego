<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project, bool $isAgent = false): User
    {
        $user = User::factory()->create(['is_admin' => false, 'is_agent' => $isAgent]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_admin_can_do_everything(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $sprint = Sprint::factory()->create();

        $this->assertTrue($admin->can('view', $sprint));
        $this->assertTrue($admin->can('update', $sprint));
        $this->assertTrue($admin->can('approve', $sprint));
    }

    public function test_team_member_can_write_and_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('team', $project);

        $this->assertTrue($user->can('view', $sprint));
        $this->assertTrue($user->can('update', $sprint));
        $this->assertTrue($user->can('approve', $sprint));
    }

    public function test_client_is_read_only_and_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('client', $project);

        $this->assertTrue($user->can('view', $sprint));
        $this->assertFalse($user->can('update', $sprint));
        $this->assertFalse($user->can('approve', $sprint));
    }

    public function test_agent_team_member_can_write_but_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $agent = $this->member('team', $project, isAgent: true);

        $this->assertTrue($agent->can('update', $sprint));
        $this->assertFalse($agent->can('approve', $sprint)); // only humans approve
    }

    public function test_non_member_cannot_view(): void
    {
        $sprint = Sprint::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $sprint));
    }
}
