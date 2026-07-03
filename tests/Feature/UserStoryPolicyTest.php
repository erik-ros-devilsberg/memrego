<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStoryPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project, bool $isAgent = false): User
    {
        $user = User::factory()->create(['is_admin' => false, 'is_agent' => $isAgent]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_product_owner_owns_the_backlog(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $this->assertTrue($user->can('create', [UserStory::class, $project]));
        $this->assertTrue($user->can('update', $story));
        $this->assertTrue($user->can('delete', $story));
    }

    public function test_developer_can_read_but_never_authors_the_backlog(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('developer', $project);

        // A developer executes, it does not own the backlog.
        $this->assertTrue($user->can('view', $story));
        $this->assertFalse($user->can('create', [UserStory::class, $project]));
        $this->assertFalse($user->can('update', $story));
        $this->assertFalse($user->can('delete', $story));
    }

    public function test_stakeholder_can_read_but_not_write(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('stakeholder', $project);

        $this->assertTrue($user->can('view', $story));
        $this->assertFalse($user->can('update', $story));
        $this->assertFalse($user->can('delete', $story));
    }
}
