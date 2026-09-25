<?php

namespace Tests\Feature\Api\SprintTasks;

use App\Models\Project;
use App\Models\SprintTaskStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Removing a member hands their unfinished work back to the pool: open and
 * in-progress tasks on that project are unassigned and reopened. Done tasks keep
 * the assignee as a record, and other projects are untouched.
 */
class MemberRemovalTest extends TestCase
{
    use RefreshDatabase;
    use SprintTaskHelpers;

    public function test_removing_a_member_unassigns_their_unfinished_tasks_on_that_project(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $open = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::OPEN]);
        $working = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::IN_PROGRESS]);
        $done = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::DONE]);

        $otherProject = Project::factory()->create();
        $otherProject->users()->attach($dev->id, ['role' => 'developer']);
        $elsewhere = $this->task($this->sprint($otherProject), ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::IN_PROGRESS]);

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.members.destroy', ['project' => $project->slug, 'user' => $dev->id]))
            ->assertNoContent();

        foreach ([$open, $working] as $task) {
            $this->assertNull($task->fresh()->assignee_id);
            $this->assertSame(SprintTaskStatus::OPEN, $task->fresh()->status);
        }
        $this->assertSame($dev->id, $done->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::DONE, $done->fresh()->status);
        $this->assertSame($dev->id, $elsewhere->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::IN_PROGRESS, $elsewhere->fresh()->status);
    }

    public function test_demotion_to_stakeholder_releases_their_unfinished_tasks(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $working = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::IN_PROGRESS]);
        $done = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::DONE]);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.members.update', ['project' => $project->slug, 'user' => $dev->id]), ['role' => 'stakeholder'])
            ->assertOk();

        // A stakeholder can't hold or progress tasks, so the work goes back to the pool.
        $this->assertNull($working->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::OPEN, $working->fresh()->status);
        $this->assertSame($dev->id, $done->fresh()->assignee_id);
    }

    public function test_a_role_change_between_task_holding_roles_keeps_their_tasks(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $admin = $this->admin();
        $dev = $this->member('developer', $project);
        $working = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::IN_PROGRESS]);

        $this->actingAs($admin)
            ->patchJson(route('api.projects.members.update', ['project' => $project->slug, 'user' => $dev->id]), ['role' => 'product-owner'])
            ->assertOk();

        $this->assertSame($dev->id, $working->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::IN_PROGRESS, $working->fresh()->status);
    }
}
