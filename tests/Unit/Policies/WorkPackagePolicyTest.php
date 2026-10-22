<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Decision logic for WorkPackagePolicy. Reading follows membership; product-owners
 * and developers write, product-owners delete. Assignment: a product-owner
 * assigns anyone; a developer claims an unassigned work package for themselves and hands
 * over or releases their own. Status: the assignee or a product-owner. Admins
 * bypass everything.
 */
class WorkPackagePolicyTest extends TestCase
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

    private function workPackage(?User $assignee = null): WorkPackage
    {
        return WorkPackage::factory()->create([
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
        $workPackage = $this->workPackage();

        foreach (['product-owner', 'developer', 'stakeholder'] as $role) {
            $this->assertTrue($this->member($role)->can('view', $workPackage), $role);
        }
        $this->assertFalse(User::factory()->create()->can('view', $workPackage));
    }

    #[DataProvider('writers')]
    public function test_writers_can_create_and_edit(string $role): void
    {
        $user = $this->member($role);

        $this->assertTrue($user->can('create', [WorkPackage::class, $this->sprint]));
        $this->assertTrue($user->can('update', $this->workPackage()));
    }

    public function test_stakeholder_cannot_write(): void
    {
        $stakeholder = $this->member('stakeholder');
        $workPackage = $this->workPackage();

        $this->assertFalse($stakeholder->can('create', [WorkPackage::class, $this->sprint]));
        $this->assertFalse($stakeholder->can('update', $workPackage));
        $this->assertFalse($stakeholder->can('delete', $workPackage));
        $this->assertFalse($stakeholder->can('assign', [$workPackage, $stakeholder]));
        $this->assertFalse($stakeholder->can('changeStatus', $workPackage));
    }

    public function test_only_product_owner_deletes(): void
    {
        $workPackage = $this->workPackage();

        $this->assertTrue($this->member('product-owner')->can('delete', $workPackage));
        $this->assertFalse($this->member('developer')->can('delete', $workPackage));
    }

    public function test_admin_bypasses_everything(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $workPackage = $this->workPackage($this->member('developer'));

        $this->assertTrue($admin->can('delete', $workPackage));
        $this->assertTrue($admin->can('assign', [$workPackage, null]));
        $this->assertTrue($admin->can('changeStatus', $workPackage));
    }

    public function test_product_owner_of_another_project_can_do_nothing(): void
    {
        $foreignOwner = User::factory()->create(['is_admin' => false]);
        Project::factory()->create()->users()->attach($foreignOwner->id, ['role' => 'product-owner']);
        $workPackage = $this->workPackage();

        $this->assertFalse($foreignOwner->can('view', $workPackage));
        $this->assertFalse($foreignOwner->can('assign', [$workPackage, $foreignOwner]));
        $this->assertFalse($foreignOwner->can('delete', $workPackage));
    }

    // --- assignment -------------------------------------------------------------

    public function test_product_owner_assigns_reassigns_and_unassigns_any_work_package(): void
    {
        $owner = $this->member('product-owner');
        $a = $this->member('developer');
        $b = $this->member('developer');

        $this->assertTrue($owner->can('assign', [$this->workPackage(), $a]));
        $this->assertTrue($owner->can('assign', [$this->workPackage($a), $b]));
        $this->assertTrue($owner->can('assign', [$this->workPackage($a), null]));
    }

    public function test_developer_can_claim_an_unassigned_work_package_for_themselves_only(): void
    {
        $dev = $this->member('developer');
        $other = $this->member('developer');
        $workPackage = $this->workPackage();

        $this->assertTrue($dev->can('assign', [$workPackage, $dev]));
        $this->assertFalse($dev->can('assign', [$workPackage, $other]));
    }

    public function test_developer_can_hand_over_or_release_their_own_work_package(): void
    {
        $dev = $this->member('developer');
        $other = $this->member('developer');
        $workPackage = $this->workPackage($dev);

        $this->assertTrue($dev->can('assign', [$workPackage, $other]));
        $this->assertTrue($dev->can('assign', [$workPackage, null]));
    }

    public function test_developer_cannot_take_or_move_someone_elses_work_package(): void
    {
        $dev = $this->member('developer');
        $holder = $this->member('developer');
        $third = $this->member('developer');
        $workPackage = $this->workPackage($holder);

        $this->assertFalse($dev->can('assign', [$workPackage, $dev]));
        $this->assertFalse($dev->can('assign', [$workPackage, $third]));
        $this->assertFalse($dev->can('assign', [$workPackage, null]));
    }

    // --- status -----------------------------------------------------------------

    public function test_assignee_and_product_owner_change_status(): void
    {
        $dev = $this->member('developer');
        $workPackage = $this->workPackage($dev);

        $this->assertTrue($dev->can('changeStatus', $workPackage));
        $this->assertTrue($this->member('product-owner')->can('changeStatus', $workPackage));
    }

    public function test_other_developers_cannot_change_status(): void
    {
        $workPackage = $this->workPackage($this->member('developer'));

        $this->assertFalse($this->member('developer')->can('changeStatus', $workPackage));
        $this->assertFalse($this->member('developer')->can('changeStatus', $this->workPackage()));
    }

    public function test_an_assignee_who_left_the_project_cannot_change_status(): void
    {
        $dev = $this->member('developer');
        $workPackage = $this->workPackage($dev);
        $this->project->users()->detach($dev->id);

        $this->assertFalse($dev->fresh()->can('changeStatus', $workPackage));
    }
}
