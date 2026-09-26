<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Removing a member hands their unfinished work back to the pool: open and
 * in-progress work packages on that project are unassigned and reopened. Done work packages keep
 * the assignee as a record, and other projects are untouched.
 */
class MemberRemovalTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public function test_removing_a_member_unassigns_their_unfinished_work_packages_on_that_project(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $open = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::OPEN]);
        $working = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $done = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::DONE]);

        $otherProject = Project::factory()->create();
        $otherProject->users()->attach($dev->id, ['role' => 'developer']);
        $elsewhere = $this->workPackage($this->sprint($otherProject), ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.members.destroy', ['project' => $project->slug, 'user' => $dev->id]))
            ->assertNoContent();

        foreach ([$open, $working] as $workPackage) {
            $this->assertNull($workPackage->fresh()->assignee_id);
            $this->assertSame(WorkPackageStatus::OPEN, $workPackage->fresh()->status);
        }
        $this->assertSame($dev->id, $done->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::DONE, $done->fresh()->status);
        $this->assertSame($dev->id, $elsewhere->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::IN_PROGRESS, $elsewhere->fresh()->status);
    }

    public function test_demotion_to_stakeholder_releases_their_unfinished_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $working = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $done = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::DONE]);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.members.update', ['project' => $project->slug, 'user' => $dev->id]), ['role' => 'stakeholder'])
            ->assertOk();

        // A stakeholder can't hold or progress work packages, so the work goes back to the pool.
        $this->assertNull($working->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::OPEN, $working->fresh()->status);
        $this->assertSame($dev->id, $done->fresh()->assignee_id);
    }

    public function test_a_role_change_between_work_package_holding_roles_keeps_their_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $admin = $this->admin();
        $dev = $this->member('developer', $project);
        $working = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        $this->actingAs($admin)
            ->patchJson(route('api.projects.members.update', ['project' => $project->slug, 'user' => $dev->id]), ['role' => 'product-owner'])
            ->assertOk();

        $this->assertSame($dev->id, $working->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::IN_PROGRESS, $working->fresh()->status);
    }
}
