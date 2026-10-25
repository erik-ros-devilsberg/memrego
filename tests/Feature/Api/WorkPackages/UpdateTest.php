<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PATCH a work package: `title` (product-owner or developer) and/or `status` (assignee or
 * product-owner). Only an assigned work package can be in progress.
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $this->workPackage($sprint))), ['title' => 'x'])
            ->assertUnauthorized();
    }

    public function test_developer_edits_title(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['title' => 'Old']);

        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['title' => 'New'])
            ->assertOk()
            ->assertJsonPath('data.title', 'New');
    }

    public function test_stakeholder_cannot_edit_title(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['title' => 'Old']);

        $this->actingAs($this->member('stakeholder', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['title' => 'New'])
            ->assertForbidden();

        $this->assertSame('Old', $workPackage->fresh()->title);
    }

    public function test_assignee_moves_their_work_package_through_the_states(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $url = route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage));

        foreach (['in_progress', 'done', 'open', 'done'] as $status) {
            $this->actingAs($dev)->patchJson($url, ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }
    }

    public function test_product_owner_changes_status_of_any_assigned_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done'])
            ->assertOk();
    }

    public function test_another_developer_cannot_change_status(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);

        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done'])
            ->assertForbidden();

        $this->assertSame(WorkPackageStatus::OPEN, $workPackage->fresh()->status);
    }

    public function test_developer_may_edit_title_but_not_status_of_someone_elses_work_package_in_one_request(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['title' => 'Old', 'assignee_id' => $this->member('developer', $project)->id]);

        // Both rights are checked; the request is all-or-nothing.
        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['title' => 'New', 'status' => 'done'])
            ->assertForbidden();

        $this->assertSame('Old', $workPackage->fresh()->title);
    }

    public function test_unassigned_work_package_cannot_be_in_progress(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'in_progress'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_product_owner_can_finish_an_unassigned_work_package_naming_who_did_it(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'done', 'assignee_id' => $this->member('developer', $project)->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'done');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);

        $this->actingAs($dev)
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => 'blocked'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_sprint_and_position_cannot_be_changed_here(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $workPackage = $this->workPackage($sprint, ['position' => 1]);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), [
                'title' => 'Changed',
                'position' => 9,
                'sprint_id' => $this->sprint($project)->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('work_packages', ['id' => $workPackage->id, 'position' => 1, 'sprint_id' => $sprint->id]);
    }

    public function test_work_package_from_another_sprint_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $foreignWorkPackage = $this->workPackage($this->sprint($project));

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $foreignWorkPackage)), ['title' => 'x'])
            ->assertNotFound();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->outsider())
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $this->workPackage($sprint))), ['title' => 'x'])
            ->assertNotFound();
    }
}
