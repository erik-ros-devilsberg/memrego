<?php

namespace Tests\Unit\Models;

use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Storage rules for sprint work packages: ordered under their sprint, deleted with it,
 * and left unassigned (and no longer in progress) when the assignee is deleted.
 */
class WorkPackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sprint_has_its_work_packages_in_position_order(): void
    {
        $sprint = Sprint::factory()->create();
        WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 2, 'text' => 'B']);
        WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 1, 'text' => 'A']);

        $this->assertSame(['A', 'B'], $sprint->workPackages->pluck('text')->all());
        $this->assertTrue($sprint->workPackages->first()->sprint->is($sprint));
    }

    public function test_work_packages_are_deleted_with_their_sprint(): void
    {
        $sprint = Sprint::factory()->create();
        WorkPackage::factory()->count(2)->create(['sprint_id' => $sprint->id]);

        $sprint->delete();

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_deleting_the_assignee_unassigns_and_reopens_in_progress_work_packages(): void
    {
        $user = User::factory()->create();
        $working = WorkPackage::factory()->create(['assignee_id' => $user->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $finished = WorkPackage::factory()->create(['assignee_id' => $user->id, 'status' => WorkPackageStatus::DONE]);

        $user->delete();

        $this->assertNull($working->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::OPEN, $working->fresh()->status);
        $this->assertNull($finished->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::DONE, $finished->fresh()->status);
    }

    public function test_status_vocabulary(): void
    {
        $this->assertSame(['open', 'in_progress', 'done'], WorkPackageStatus::all());
    }
}
