<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision-logic tests for ProjectPolicy — the negatives and cross-project edges
 * a feature test tends to skip. Membership is a pivot query, so these need a DB;
 * factories supply the state.
 */
class ProjectPolicyTest extends TestCase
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
        $project = Project::factory()->create();

        $this->assertTrue($admin->can('view', $project));
        $this->assertTrue($admin->can('update', $project));
        $this->assertTrue($admin->can('create', Project::class));
        $this->assertTrue($admin->can('delete', $project));
    }

    public function test_a_user_with_no_role_on_the_project_cannot_view_or_update(): void
    {
        $project = Project::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $project));
        $this->assertFalse($outsider->can('update', $project));
    }

    public function test_only_product_owner_can_update(): void
    {
        $project = Project::factory()->create();

        $this->assertTrue($this->member('product-owner', $project)->can('update', $project));
        $this->assertFalse($this->member('developer', $project)->can('update', $project));
        $this->assertFalse($this->member('stakeholder', $project)->can('update', $project));
    }

    public function test_any_member_can_view_regardless_of_role(): void
    {
        $project = Project::factory()->create();

        $this->assertTrue($this->member('product-owner', $project)->can('view', $project));
        $this->assertTrue($this->member('developer', $project)->can('view', $project));
        $this->assertTrue($this->member('stakeholder', $project)->can('view', $project));
    }

    public function test_create_and_delete_are_admin_only(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        // Even a product owner cannot create or delete — those are admin-only.
        $this->assertFalse($owner->can('create', Project::class));
        $this->assertFalse($owner->can('delete', $project));
    }

    public function test_role_on_one_project_does_not_grant_access_to_another(): void
    {
        $owned = Project::factory()->create();
        $foreign = Project::factory()->create();

        // Product owner on `owned`, nothing on `foreign`.
        $user = $this->member('product-owner', $owned);

        $this->assertTrue($user->can('update', $owned));
        $this->assertFalse($user->can('view', $foreign));
        $this->assertFalse($user->can('update', $foreign));
    }

    public function test_manage_member_reads_the_roster_role_of_a_member_loaded_through_this_project(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $this->member('developer', $project);
        $this->member('product-owner', $project);

        // Roster rows carry their role in `pivot`; the decision must match it.
        foreach ($project->users as $row) {
            $expected = $row->pivot->role !== 'product-owner';
            $this->assertSame($expected, $owner->can('manageMember', [$project, $row]), "row role {$row->pivot->role}");
        }
    }

    public function test_manage_member_ignores_a_pivot_from_another_project(): void
    {
        $here = Project::factory()->create();
        $elsewhere = Project::factory()->create();
        $owner = $this->member('product-owner', $here);
        $target = $this->member('developer', $here);
        $elsewhere->users()->attach($target->id, ['role' => 'product-owner']);

        // Loaded through the other project's roster, the target's pivot says
        // product-owner. On this project they are a developer, so the owner may
        // manage them.
        $viaElsewhere = $elsewhere->users()->whereKey($target->id)->first();

        $this->assertSame('product-owner', $viaElsewhere->pivot->role);
        $this->assertTrue($owner->can('manageMember', [$here, $viaElsewhere]));
    }

    public function test_manage_member_falls_back_to_the_lookup_without_a_pivot(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $otherOwner = $this->member('product-owner', $project);
        $developer = $this->member('developer', $project);

        // Freshly fetched users (as the update/destroy routes bind them) have no pivot.
        $this->assertFalse($owner->can('manageMember', [$project, User::find($otherOwner->id)]));
        $this->assertTrue($owner->can('manageMember', [$project, User::find($developer->id)]));
    }
}
