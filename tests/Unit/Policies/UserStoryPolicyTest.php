<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision-logic tests for UserStoryPolicy: view mirrors project membership,
 * write requires product-owner. Focus on the negatives and the cross-project
 * isolation feature tests gloss over.
 */
class UserStoryPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_admin_bypasses_every_check(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $story = UserStory::factory()->create();

        $this->assertTrue($admin->can('view', $story));
        $this->assertTrue($admin->can('update', $story));
        $this->assertTrue($admin->can('delete', $story));
    }

    public function test_non_member_can_do_nothing(): void
    {
        $story = UserStory::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $story));
        $this->assertFalse($outsider->can('update', $story));
        $this->assertFalse($outsider->can('delete', $story));
    }

    public function test_any_member_can_view(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        $this->assertTrue($this->member('product-owner', $project)->can('view', $story));
        $this->assertTrue($this->member('developer', $project)->can('view', $story));
        $this->assertTrue($this->member('stakeholder', $project)->can('view', $story));
    }

    public function test_only_product_owner_can_write(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        $owner = $this->member('product-owner', $project);
        $this->assertTrue($owner->can('create', [UserStory::class, $project]));
        $this->assertTrue($owner->can('update', $story));
        $this->assertTrue($owner->can('delete', $story));

        foreach (['developer', 'stakeholder'] as $role) {
            $user = $this->member($role, $project);
            $this->assertFalse($user->can('update', $story), "{$role} must not update");
            // Array form targets UserStoryPolicy::create, not ProjectPolicy::create.
            $this->assertFalse($user->can('create', [UserStory::class, $project]), "{$role} must not create");
            $this->assertFalse($user->can('delete', $story), "{$role} must not delete");
        }
    }

    public function test_product_owner_role_does_not_reach_a_story_on_another_project(): void
    {
        $ownedProject = Project::factory()->create();
        $foreignStory = UserStory::factory()->create(); // its own project

        $owner = $this->member('product-owner', $ownedProject);

        $this->assertFalse($owner->can('view', $foreignStory));
        $this->assertFalse($owner->can('update', $foreignStory));
        $this->assertFalse($owner->can('delete', $foreignStory));
    }

    public function test_write_follows_the_storys_own_project_when_roles_differ(): void
    {
        // product-owner on A, developer on B; a story on B must follow the B role.
        $projectA = Project::factory()->create();
        $projectB = Project::factory()->create();

        $user = $this->member('product-owner', $projectA);
        $projectB->users()->attach($user->id, ['role' => 'developer']);

        $storyB = UserStory::factory()->create(['project_id' => $projectB->id]);

        $this->assertTrue($user->can('view', $storyB));    // any member views
        $this->assertFalse($user->can('update', $storyB));  // but developer cannot write
    }
}
