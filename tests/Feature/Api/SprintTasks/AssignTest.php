<?php

namespace Tests\Feature\Api\SprintTasks;

use App\Models\Project;
use App\Models\SprintTask;
use App\Models\SprintTaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PUT …/tasks/{task}/assignee { user_id | null }. Product-owner assigns anyone;
 * a developer claims an unassigned task or hands over / releases their own.
 * Any change of assignee resets the task to `open`.
 */
class AssignTest extends TestCase
{
    use RefreshDatabase;
    use SprintTaskHelpers;

    private function assign(User $actor, Project $project, $sprint, $task, ?int $userId)
    {
        return $this->actingAs($actor)
            ->putJson(route('api.projects.sprints.tasks.assign', $this->params($project, $sprint, $task)), ['user_id' => $userId]);
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->putJson(route('api.projects.sprints.tasks.assign', $this->params($project, $sprint, $this->task($sprint))), ['user_id' => null])
            ->assertUnauthorized();
    }

    public function test_product_owner_assigns_reassigns_and_unassigns(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $task = $this->task($sprint);

        $this->assign($owner, $project, $sprint, $task, $a->id)->assertOk()->assertJsonPath('data.assignee.id', $a->id);
        $this->assign($owner, $project, $sprint, $task, $owner->id)->assertOk()->assertJsonPath('data.assignee.id', $owner->id);
        $this->assign($owner, $project, $sprint, $task, null)->assertOk()->assertJsonPath('data.assignee', null);
    }

    public function test_developer_claims_an_unassigned_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $task = $this->task($sprint);

        $this->assign($dev, $project, $sprint, $task, $dev->id)->assertOk()->assertJsonPath('data.assignee.id', $dev->id);
    }

    public function test_developer_cannot_assign_an_unassigned_task_to_someone_else(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $task = $this->task($sprint);

        $this->assign($dev, $project, $sprint, $task, $other->id)->assertForbidden();
        $this->assertNull($task->fresh()->assignee_id);
    }

    public function test_developer_hands_over_and_releases_their_own_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $handOver = $this->task($sprint, ['assignee_id' => $dev->id]);
        $release = $this->task($sprint, ['assignee_id' => $dev->id]);

        $this->assign($dev, $project, $sprint, $handOver, $other->id)->assertOk()->assertJsonPath('data.assignee.id', $other->id);
        $this->assign($dev, $project, $sprint, $release, null)->assertOk()->assertJsonPath('data.assignee', null);
    }

    public function test_developer_cannot_take_someone_elses_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $holder = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $holder->id]);

        $this->assign($dev, $project, $sprint, $task, $dev->id)->assertForbidden();
        $this->assign($dev, $project, $sprint, $task, null)->assertForbidden();
        $this->assertSame($holder->id, $task->fresh()->assignee_id);
    }

    public function test_stakeholder_cannot_assign(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $stakeholder = $this->member('stakeholder', $project);

        $this->assign($stakeholder, $project, $sprint, $this->task($sprint), $stakeholder->id)->assertForbidden();
    }

    public function test_assignee_must_be_a_developer_or_product_owner_of_the_project(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $task = $this->task($sprint);
        $foreignDev = User::factory()->create();
        Project::factory()->create()->users()->attach($foreignDev->id, ['role' => 'developer']);

        foreach ([$this->member('stakeholder', $project)->id, $foreignDev->id, $this->admin()->id, 999999] as $userId) {
            $this->assign($owner, $project, $sprint, $task, $userId)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user_id');
        }

        $this->assertNull($task->fresh()->assignee_id);
    }

    public function test_developer_handing_over_to_a_stakeholder_is_422(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $dev->id]);

        $this->assign($dev, $project, $sprint, $task, $this->member('stakeholder', $project)->id)
            ->assertUnprocessable();
        $this->assertSame($dev->id, $task->fresh()->assignee_id);
    }

    public function test_changing_the_assignee_resets_the_task_to_open(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $b = $this->member('developer', $project);
        $inProgress = $this->task($sprint, ['assignee_id' => $a->id, 'status' => SprintTaskStatus::IN_PROGRESS]);
        $done = $this->task($sprint, ['assignee_id' => $a->id, 'status' => SprintTaskStatus::DONE]);

        $this->assign($owner, $project, $sprint, $inProgress, $b->id)->assertOk()->assertJsonPath('data.status', 'open');
        $this->assign($owner, $project, $sprint, $done, null)->assertOk()->assertJsonPath('data.status', 'open');
    }

    public function test_reassigning_to_the_same_person_keeps_the_status(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $dev->id, 'status' => SprintTaskStatus::IN_PROGRESS]);

        // A repeated claim is a no-op, not a reset.
        $this->assign($dev, $project, $sprint, $task, $dev->id)->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_user_id_must_be_present_even_when_null(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->putJson(route('api.projects.sprints.tasks.assign', $this->params($project, $sprint, $this->task($sprint))), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $outsider = $this->outsider();

        $this->assign($outsider, $project, $sprint, $this->task($sprint), $outsider->id)->assertNotFound();
    }

    public function test_agent_token_is_rejected_on_the_human_surface(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($dev, $project))
            ->putJson(route('api.projects.sprints.tasks.assign', $this->params($project, $sprint, $this->task($sprint))), ['user_id' => $dev->id])
            ->assertForbidden();
    }

    /**
     * Stand in for a concurrent request: as soon as this request has loaded the
     * task, someone else's write lands in the database behind its back.
     */
    private function concurrentlyAssign(SprintTask $task, ?int $userId): void
    {
        $fired = false;
        SprintTask::retrieved(function (SprintTask $loaded) use ($task, $userId, &$fired) {
            if (! $fired && $loaded->id === $task->id) {
                $fired = true;
                DB::table('sprint_tasks')->where('id', $task->id)->update(['assignee_id' => $userId]);
            }
        });
    }

    public function test_losing_a_claim_race_is_409_and_the_winner_keeps_the_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $winner = $this->member('developer', $project);
        $loser = $this->member('developer', $project);
        $task = $this->task($sprint);

        $this->concurrentlyAssign($task, $winner->id);

        $this->assign($loser, $project, $sprint, $task, $loser->id)
            ->assertStatus(409);
        $this->assertSame($winner->id, $task->fresh()->assignee_id);
    }

    public function test_a_handover_that_races_a_reassignment_is_409(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $b = $this->member('developer', $project);
        $task = $this->task($sprint, ['assignee_id' => $a->id]);

        // The owner hands A's task to B while, concurrently, it was released.
        $this->concurrentlyAssign($task, null);

        $this->assign($owner, $project, $sprint, $task, $b->id)->assertStatus(409);
        $this->assertNull($task->fresh()->assignee_id);
    }
}
