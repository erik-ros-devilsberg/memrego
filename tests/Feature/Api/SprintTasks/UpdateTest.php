<?php

namespace Tests\Feature\Api\SprintTasks;

use App\Models\Project;
use App\Models\SprintTaskStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PATCH a task: `text` (product-owner or developer) and/or `status` (assignee or
 * product-owner). Only an assigned task can be in progress.
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;
    use SprintTaskHelpers;

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $this->task($sprint))), ['text' => 'x'])
            ->assertUnauthorized();
    }

    public function test_developer_edits_text(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint, ['text' => 'Old']);

        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['text' => 'New'])
            ->assertOk()
            ->assertJsonPath('data.text', 'New');
    }

    public function test_stakeholder_cannot_edit_text(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint, ['text' => 'Old']);

        $this->actingAs($this->member('stakeholder', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['text' => 'New'])
            ->assertForbidden();

        $this->assertSame('Old', $task->fresh()->text);
    }

    public function test_assignee_moves_their_task_through_the_states(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $dev->id]);
        $url = route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task));

        foreach (['in_progress', 'done', 'open', 'done'] as $status) {
            $this->actingAs($dev)->patchJson($url, ['status' => $status])
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }
    }

    public function test_product_owner_changes_status_of_any_assigned_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint, ['assignee_id' => $this->member('developer', $project)->id]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['status' => 'done'])
            ->assertOk();
    }

    public function test_another_developer_cannot_change_status(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint, ['assignee_id' => $this->member('developer', $project)->id]);

        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['status' => 'done'])
            ->assertForbidden();

        $this->assertSame(SprintTaskStatus::OPEN, $task->fresh()->status);
    }

    public function test_developer_may_edit_text_but_not_status_of_someone_elses_task_in_one_request(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint, ['text' => 'Old', 'assignee_id' => $this->member('developer', $project)->id]);

        // Both rights are checked; the request is all-or-nothing.
        $this->actingAs($this->member('developer', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['text' => 'New', 'status' => 'done'])
            ->assertForbidden();

        $this->assertSame('Old', $task->fresh()->text);
    }

    public function test_unassigned_task_cannot_be_in_progress(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['status' => 'in_progress'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_product_owner_can_finish_an_unassigned_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['status' => 'done'])
            ->assertOk()
            ->assertJsonPath('data.status', 'done');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $dev->id]);

        $this->actingAs($dev)
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), ['status' => 'blocked'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_assignee_and_position_cannot_be_changed_here(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $task = $this->task($sprint, ['position' => 1]);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $task)), [
                'text' => 'Changed',
                'assignee_id' => $owner->id,
                'sprint_id' => $this->sprint($project)->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('sprint_tasks', ['id' => $task->id, 'assignee_id' => null, 'sprint_id' => $sprint->id]);
    }

    public function test_task_from_another_sprint_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $foreignTask = $this->task($this->sprint($project));

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $foreignTask)), ['text' => 'x'])
            ->assertNotFound();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->outsider())
            ->patchJson(route('api.projects.sprints.tasks.update', $this->params($project, $sprint, $this->task($sprint))), ['text' => 'x'])
            ->assertNotFound();
    }
}
