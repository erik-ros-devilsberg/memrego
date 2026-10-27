<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Decision-logic tests for SprintPolicy, pushed past the happy path: the
 * human-only approval gate (driven off the token model, not any retired
 * `is_agent` flag), cross-project subjects, and a user holding different roles on
 * two projects. The existing feature `SprintPolicyTest` covers the basic role
 * grid; this pins the edges.
 */
class SprintPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_admin_bypasses_every_check(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $sprint = Sprint::factory()->create();

        $this->assertTrue($admin->can('view', $sprint));
        $this->assertTrue($admin->can('update', $sprint));
        $this->assertTrue($admin->can('delete', $sprint));
        $this->assertTrue($admin->can('approve', $sprint));
        $this->assertTrue($admin->can('close', $sprint));
    }

    public function test_a_user_with_no_role_can_do_nothing(): void
    {
        $sprint = Sprint::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $sprint));
        $this->assertFalse($outsider->can('update', $sprint));
        $this->assertFalse($outsider->can('delete', $sprint));
        $this->assertFalse($outsider->can('approve', $sprint));
        $this->assertFalse($outsider->can('close', $sprint));
    }

    public function test_session_authed_product_owner_can_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);

        // No personal access token attached = a human at the dashboard.
        $this->assertTrue($owner->can('create', [Sprint::class, $project]));
        $this->assertTrue($owner->can('approve', $sprint));
        $this->assertTrue($owner->can('close', $sprint));
    }

    public function test_token_authed_product_owner_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);

        // A request carrying a personal access token is an agent; the approval
        // gate refuses it even with product-owner membership. It may still update.
        $owner->withAccessToken(new PersonalAccessToken);

        $this->assertTrue($owner->can('update', $sprint));
        $this->assertFalse($owner->can('approve', $sprint));
        $this->assertFalse($owner->can('close', $sprint));
    }

    public function test_developer_updates_but_cannot_create_delete_or_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);

        $this->assertTrue($dev->can('view', $sprint));
        $this->assertTrue($dev->can('update', $sprint));
        // Array form targets SprintPolicy::create, not ProjectPolicy::create.
        $this->assertFalse($dev->can('create', [Sprint::class, $project]));
        $this->assertFalse($dev->can('delete', $sprint));
        $this->assertFalse($dev->can('approve', $sprint));
        $this->assertFalse($dev->can('close', $sprint));
    }

    public function test_stakeholder_cannot_see_or_write_sprints(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $stakeholder = $this->member('stakeholder', $project);

        $this->assertFalse($stakeholder->can('view', $sprint));
        $this->assertFalse($stakeholder->can('update', $sprint));
        $this->assertFalse($stakeholder->can('delete', $sprint));
        $this->assertFalse($stakeholder->can('approve', $sprint));
    }

    public function test_role_is_evaluated_against_the_sprints_own_project(): void
    {
        // A user who is product-owner on project A but only developer on project B.
        // Their access to a sprint on B must follow the B role, not the A role.
        $projectA = Project::factory()->create();
        $projectB = Project::factory()->create();

        $user = $this->member('product-owner', $projectA);
        $projectB->users()->attach($user->id, ['role' => 'developer']);

        $sprintB = Sprint::factory()->create(['project_id' => $projectB->id]);

        // developer on B: can update, cannot create/delete/approve.
        $this->assertTrue($user->can('update', $sprintB));
        $this->assertFalse($user->can('create', [Sprint::class, $projectB]));
        $this->assertFalse($user->can('delete', $sprintB));
        $this->assertFalse($user->can('approve', $sprintB));
    }

    public function test_product_owner_of_a_different_project_has_no_reach(): void
    {
        $ownedProject = Project::factory()->create();
        $foreignSprint = Sprint::factory()->create(); // its own, unrelated project

        $owner = $this->member('product-owner', $ownedProject);

        $this->assertFalse($owner->can('view', $foreignSprint));
        $this->assertFalse($owner->can('update', $foreignSprint));
        $this->assertFalse($owner->can('approve', $foreignSprint));
    }
}
