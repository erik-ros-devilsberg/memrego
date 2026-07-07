<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SprintPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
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

    public function test_product_owner_can_write_and_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $this->assertTrue($user->can('view', $sprint));
        $this->assertTrue($user->can('update', $sprint));
        $this->assertTrue($user->can('approve', $sprint));
    }

    public function test_stakeholder_is_read_only_and_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('stakeholder', $project);

        $this->assertTrue($user->can('view', $sprint));
        $this->assertFalse($user->can('update', $sprint));
        $this->assertFalse($user->can('approve', $sprint));
    }

    public function test_developer_can_view_and_update_but_not_create_delete_or_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('developer', $project);

        // A developer executes work: reads and updates sprint progress...
        $this->assertTrue($user->can('view', $sprint));
        $this->assertTrue($user->can('update', $sprint));
        // ...but does not own the backlog or approve sprints.
        $this->assertFalse($user->can('create', $project));
        $this->assertFalse($user->can('delete', $sprint));
        $this->assertFalse($user->can('approve', $sprint));
    }

    public function test_token_authenticated_product_owner_can_write_but_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        // Authenticated via a personal access token = an agent. Simulate the
        // token that a bearer request would attach to the user.
        $user->withAccessToken(new PersonalAccessToken);

        $this->assertTrue($user->can('update', $sprint));
        $this->assertFalse($user->can('approve', $sprint)); // only humans (session) approve
    }

    public function test_non_member_cannot_view(): void
    {
        $sprint = Sprint::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $sprint));
    }
}
