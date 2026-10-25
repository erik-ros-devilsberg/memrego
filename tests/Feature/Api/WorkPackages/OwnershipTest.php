<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A done work package always names who did it. Done needs an assignee (named in
 * the same write when there is none), a done work package cannot be claimed or
 * released, and a product owner corrects its assignee without reopening it.
 */
class OwnershipTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public function test_done_without_an_assignee_is_refused(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignee_id');

        $this->assertSame(WorkPackageStatus::OPEN, $workPackage->fresh()->status);
    }

    public function test_done_names_who_did_it_in_the_same_write(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done', 'assignee_id' => $dev->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.assignee.id', $dev->id);
    }

    public function test_a_developer_names_only_themselves(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $url = route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage));

        $this->actingAs($dev)->patchJson($url, ['status' => 'done', 'assignee_id' => $other->id])->assertForbidden();
        $this->actingAs($dev)->patchJson($url, ['status' => 'done', 'assignee_id' => $dev->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $dev->id);
    }

    public function test_the_named_assignee_must_hold_work_on_the_project(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done', 'assignee_id' => $this->member('stakeholder', $project)->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignee_id');
    }

    public function test_an_assignee_is_only_named_when_marking_done(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['assignee_id' => $this->member('developer', $project)->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignee_id');
    }

    public function test_a_done_work_package_cannot_be_claimed(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE]);
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => $dev->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->actingAs($dev)
            ->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $workPackage)))
            ->assertJsonPath('data.can.claim', false);
        $this->assertSame(WorkPackageStatus::DONE, $workPackage->fresh()->status);
    }

    public function test_a_done_work_package_cannot_be_released(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE, 'assignee_id' => $dev->id]);

        $this->actingAs($dev)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => null])
            ->assertUnprocessable();

        $this->assertSame($dev->id, $workPackage->fresh()->assignee_id);
    }

    public function test_product_owner_corrects_the_assignee_and_it_stays_done(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $owner = $this->member('product-owner', $project);
        $done = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE, 'assignee_id' => $dev->id]);
        $unowned = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE]);

        $this->actingAs($owner)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $done)), ['user_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $other->id)
            ->assertJsonPath('data.status', 'done');

        $this->actingAs($owner)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $unowned)), ['user_id' => $dev->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'done');
    }

    public function test_a_developer_cannot_hand_over_a_done_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE, 'assignee_id' => $dev->id]);

        $this->actingAs($dev)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => $this->member('developer', $project)->id])
            ->assertUnprocessable();

        $this->assertSame($dev->id, $workPackage->fresh()->assignee_id);
    }

    public function test_a_product_owner_sees_reassign_on_a_done_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE]);

        $this->actingAs($this->member('product-owner', $project))
            ->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $workPackage)))
            ->assertJsonPath('data.can.claim', false)
            ->assertJsonPath('data.can.reassign', true);

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $workPackage)))
            ->assertJsonPath('data.can.reassign', false);
    }
}
