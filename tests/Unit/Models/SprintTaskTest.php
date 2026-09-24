<?php

namespace Tests\Unit\Models;

use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\SprintTaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Storage rules for sprint tasks: ordered under their sprint, deleted with it,
 * and left unassigned (and no longer in progress) when the assignee is deleted.
 */
class SprintTaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sprint_has_its_tasks_in_position_order(): void
    {
        $sprint = Sprint::factory()->create();
        SprintTask::factory()->create(['sprint_id' => $sprint->id, 'position' => 2, 'text' => 'B']);
        SprintTask::factory()->create(['sprint_id' => $sprint->id, 'position' => 1, 'text' => 'A']);

        $this->assertSame(['A', 'B'], $sprint->tasks->pluck('text')->all());
        $this->assertTrue($sprint->tasks->first()->sprint->is($sprint));
    }

    public function test_tasks_are_deleted_with_their_sprint(): void
    {
        $sprint = Sprint::factory()->create();
        SprintTask::factory()->count(2)->create(['sprint_id' => $sprint->id]);

        $sprint->delete();

        $this->assertDatabaseCount('sprint_tasks', 0);
    }

    public function test_deleting_the_assignee_unassigns_and_reopens_in_progress_tasks(): void
    {
        $user = User::factory()->create();
        $working = SprintTask::factory()->create(['assignee_id' => $user->id, 'status' => SprintTaskStatus::IN_PROGRESS]);
        $finished = SprintTask::factory()->create(['assignee_id' => $user->id, 'status' => SprintTaskStatus::DONE]);

        $user->delete();

        $this->assertNull($working->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::OPEN, $working->fresh()->status);
        $this->assertNull($finished->fresh()->assignee_id);
        $this->assertSame(SprintTaskStatus::DONE, $finished->fresh()->status);
    }

    public function test_status_vocabulary(): void
    {
        $this->assertSame(['open', 'in_progress', 'done'], SprintTaskStatus::all());
    }
}
