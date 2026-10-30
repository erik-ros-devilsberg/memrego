<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Decision logic for RoadmapPolicy. Every member reads roadmaps (stakeholders
 * too: they follow where the project is going); product-owners and developers
 * write them and their milestones; only a product-owner marks one chosen.
 * Admins bypass everything.
 */
class RoadmapPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Roadmap $roadmap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->roadmap = Roadmap::factory()->for($this->project)->create();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * @return array<string, array{string, bool, bool, bool}>
     */
    public static function roles(): array
    {
        // role => [view, write, choose]
        return [
            'product-owner' => ['product-owner', true, true, true],
            'developer' => ['developer', true, true, false],
            'stakeholder' => ['stakeholder', true, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_each_roles_reach(string $role, bool $view, bool $write, bool $choose): void
    {
        $user = $this->member($role);

        $this->assertSame($view, $user->can('view', $this->roadmap));
        $this->assertSame($view, $user->can('viewRoadmaps', [Roadmap::class, $this->project]));
        $this->assertSame($write, $user->can('create', [Roadmap::class, $this->project]));
        $this->assertSame($write, $user->can('update', $this->roadmap));
        $this->assertSame($write, $user->can('delete', $this->roadmap));
        $this->assertSame($choose, $user->can('choose', $this->roadmap));
    }

    public function test_a_non_member_has_no_reach(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($user->can('view', $this->roadmap));
        $this->assertFalse($user->can('create', [Roadmap::class, $this->project]));
        $this->assertFalse($user->can('update', $this->roadmap));
        $this->assertFalse($user->can('choose', $this->roadmap));
    }

    public function test_a_member_of_another_project_has_no_reach(): void
    {
        $other = Project::factory()->create();
        $user = User::factory()->create(['is_admin' => false]);
        $other->users()->attach($user->id, ['role' => 'product-owner']);

        $this->assertFalse($user->can('view', $this->roadmap));
        $this->assertFalse($user->can('update', $this->roadmap));
        $this->assertFalse($user->can('choose', $this->roadmap));
    }

    public function test_an_admin_bypasses(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertTrue($admin->can('view', $this->roadmap));
        $this->assertTrue($admin->can('create', [Roadmap::class, $this->project]));
        $this->assertTrue($admin->can('delete', $this->roadmap));
        $this->assertTrue($admin->can('choose', $this->roadmap));
    }
}
