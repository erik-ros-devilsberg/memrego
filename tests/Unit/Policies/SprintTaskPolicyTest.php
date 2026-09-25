<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Decision logic for SprintTaskPolicy. Reading follows membership; product-owners
 * and developers write, product-owners delete. Assignment: a product-owner
 * assigns anyone; a developer claims an unassigned task for themselves and hands
 * over or releases their own. Status: the assignee or a product-owner. Admins
 * bypass everything.
 */
class SprintTaskPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Sprint $sprint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->sprint = Sprint::factory()->create(['project_id' => $this->project->id]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function task(?User $assignee = null): SprintTask
    {
        return SprintTask::factory()->create([
            'sprint_id' => $this->sprint->id,
            'assignee_id' => $assignee?->id,
        ]);
    }

    public static function writers(): array
    {
        return ['product-owner' => ['product-owner'], 'developer' => ['developer']];
    }

    // --- read / write / delete --------------------------------------------------

    public function test_every_member_can_view_and_a_non_member_cannot(): void
    {
        $task = $this->task();

        foreach (['product-owner', 'developer', 'stakeholder'] as $role) {
            $this->assertTrue($this->member($role)->can('view', $task), $role);
        }
        $this->assertFalse(User::factory()->create()->can('view', $task));
    }

    #[DataProvider('writers')]
    public function test_writers_can_create_and_edit(string $role): void
    {
        $user = $this->member($role);

        $this->assertTrue($user->can('create', [SprintTask::class, $this->sprint]));
        $this->assertTrue($user->can('update', $this->task()));
    }

    public function test_stakeholder_cannot_write(): void
    {
        $stakeholder = $this->member('stakeholder');
        $task = $this->task();

        $this->assertFalse($stakeholder->can('create', [SprintTask::class, $this->sprint]));
        $this->assertFalse($stakeholder->can('update', $task));
        $this->assertFalse($stakeholder->can('delete', $task));
        $this->assertFalse($stakeholder->can('assign', [$task, $stakeholder]));
        $this->assertFalse($stakeholder->can('changeStatus', $task));
    }

    public function test_only_product_owner_deletes(): void
    {
        $task = $this->task();

        $this->assertTrue($this->member('product-owner')->can('delete', $task));
        $this->assertFalse($this->member('developer')->can('delete', $task));
    }

    public function test_admin_bypasses_everything(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $task = $this->task($this->member('developer'));

        $this->assertTrue($admin->can('delete', $task));
        $this->assertTrue($admin->can('assign', [$task, null]));
        $this->assertTrue($admin->can('changeStatus', $task));
    }

    public function test_product_owner_of_another_project_can_do_nothing(): void
    {
        $foreignOwner = User::factory()->create(['is_admin' => false]);
        Project::factory()->create()->users()->attach($foreignOwner->id, ['role' => 'product-owner']);
        $task = $this->task();

        $this->assertFalse($foreignOwner->can('view', $task));
        $this->assertFalse($foreignOwner->can('assign', [$task, $foreignOwner]));
        $this->assertFalse($foreignOwner->can('delete', $task));
    }

    // --- assignment -------------------------------------------------------------

    public function test_product_owner_assigns_reassigns_and_unassigns_any_task(): void
    {
        $owner = $this->member('product-owner');
        $a = $this->member('developer');
        $b = $this->member('developer');

        $this->assertTrue($owner->can('assign', [$this->task(), $a]));
        $this->assertTrue($owner->can('assign', [$this->task($a), $b]));
        $this->assertTrue($owner->can('assign', [$this->task($a), null]));
    }

    public function test_developer_can_claim_an_unassigned_task_for_themselves_only(): void
    {
        $dev = $this->member('developer');
        $other = $this->member('developer');
        $task = $this->task();

        $this->assertTrue($dev->can('assign', [$task, $dev]));
        $this->assertFalse($dev->can('assign', [$task, $other]));
    }

    public function test_developer_can_hand_over_or_release_their_own_task(): void
    {
        $dev = $this->member('developer');
        $other = $this->member('developer');
        $task = $this->task($dev);

        $this->assertTrue($dev->can('assign', [$task, $other]));
        $this->assertTrue($dev->can('assign', [$task, null]));
    }

    public function test_developer_cannot_take_or_move_someone_elses_task(): void
    {
        $dev = $this->member('developer');
        $holder = $this->member('developer');
        $third = $this->member('developer');
        $task = $this->task($holder);

        $this->assertFalse($dev->can('assign', [$task, $dev]));
        $this->assertFalse($dev->can('assign', [$task, $third]));
        $this->assertFalse($dev->can('assign', [$task, null]));
    }

    // --- status -----------------------------------------------------------------

    public function test_assignee_and_product_owner_change_status(): void
    {
        $dev = $this->member('developer');
        $task = $this->task($dev);

        $this->assertTrue($dev->can('changeStatus', $task));
        $this->assertTrue($this->member('product-owner')->can('changeStatus', $task));
    }

    public function test_other_developers_cannot_change_status(): void
    {
        $task = $this->task($this->member('developer'));

        $this->assertFalse($this->member('developer')->can('changeStatus', $task));
        $this->assertFalse($this->member('developer')->can('changeStatus', $this->task()));
    }

    public function test_an_assignee_who_left_the_project_cannot_change_status(): void
    {
        $dev = $this->member('developer');
        $task = $this->task($dev);
        $this->project->users()->detach($dev->id);

        $this->assertFalse($dev->fresh()->can('changeStatus', $task));
    }
}
