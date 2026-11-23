<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deleting a user: an admin deletes anyone, a user deletes their own account,
 * nobody else. The endpoint does the cleanup itself: their unfinished work
 * packages go back to the pool, done ones keep their record without an owner,
 * their tokens die, and each of their projects is told.
 */
class UserDestroyTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = $this->user();
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(User $user): string
    {
        return route('api.users.destroy', $user);
    }

    public function test_an_admin_deletes_any_user(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $target = $this->user();

        $this->actingAs($admin)->deleteJson($this->url($target))->assertNoContent();

        $this->assertModelMissing($target);
    }

    public function test_a_user_deletes_their_own_account_and_is_signed_out(): void
    {
        $user = $this->user();

        $this->actingAs($user)->deleteJson($this->url($user), ['password' => 'password'])->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertGuest('web');
    }

    public function test_deleting_your_own_account_needs_your_current_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->deleteJson($this->url($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->actingAs($user)->deleteJson($this->url($user), ['password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertNotNull($user->fresh());
    }

    public function test_nobody_else_deletes_a_user(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $developer = $this->member('developer', $project);

        $this->actingAs($owner)->deleteJson($this->url($developer))->assertForbidden();

        $this->assertModelExists($developer);
    }

    public function test_unauthenticated_gets_401(): void
    {
        $this->deleteJson($this->url($this->user()))->assertUnauthorized();
    }

    public function test_an_agent_token_cannot_delete_a_user(): void
    {
        $user = $this->user();
        $token = $user->createToken('agent', [])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")->deleteJson($this->url($user))->assertForbidden();

        $this->assertModelExists($user);
    }

    public function test_their_unfinished_work_goes_back_to_the_pool_and_done_work_keeps_no_owner(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $open = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id, 'status' => WorkPackageStatus::OPEN]);
        $started = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $done = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id, 'status' => WorkPackageStatus::DONE]);

        $this->actingAs($developer)->deleteJson($this->url($developer), ['password' => 'password'])->assertNoContent();

        $this->assertNull($open->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::OPEN, $started->fresh()->status);
        $this->assertNull($started->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::DONE, $done->fresh()->status);
        $this->assertNull($done->fresh()->assignee_id);
    }

    public function test_a_done_work_package_without_an_owner_can_still_be_edited(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $owner = $this->member('product-owner', $project);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $done = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id, 'status' => WorkPackageStatus::DONE]);
        $this->actingAs($developer)->deleteJson($this->url($developer), ['password' => 'password'])->assertNoContent();

        $this->actingAs($owner)
            ->patchJson(route('api.projects.sprints.work-packages.update', [$project, $sprint, $done]), ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed');
    }

    public function test_their_tokens_are_revoked(): void
    {
        $user = $this->user();
        $user->createToken('agent', []);
        $user->createToken('other', []);

        $this->actingAs($user)->deleteJson($this->url($user), ['password' => 'password'])->assertNoContent();

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id, 'tokenable_type' => User::class]);
    }

    public function test_the_sole_product_owner_may_be_deleted(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->deleteJson($this->url($owner), ['password' => 'password'])->assertNoContent();

        $this->assertSame(0, $project->users()->count());
    }

    public function test_the_last_admin_cannot_delete_themselves(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $admin->createToken('agent', []);

        $this->actingAs($admin)->deleteJson($this->url($admin), ['password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user');

        $this->assertModelExists($admin);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $admin->id]);
    }

    public function test_an_admin_deletes_themselves_while_another_admin_remains(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $this->user(['is_admin' => true]);

        $this->actingAs($admin)->deleteJson($this->url($admin), ['password' => 'password'])->assertNoContent();

        $this->assertModelMissing($admin);
    }

    public function test_an_admin_deletes_another_admin(): void
    {
        $admin = $this->user(['is_admin' => true]);
        $other = $this->user(['is_admin' => true]);

        $this->actingAs($admin)->deleteJson($this->url($other))->assertNoContent();

        $this->assertModelMissing($other);
    }
}
