<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStoryControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/stories")->assertStatus(401);
    }

    public function test_member_sees_only_their_projects_stories(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->count(2)->create(['project_id' => $project->id]);
        $other = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $other->id]);

        $user = $this->member('product-owner', $project);

        $response = $this->actingAs($user)->getJson("/api/projects/{$project->slug}/stories");
        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));

        // The project they are not attached to is hidden entirely (404, don't leak existence).
        $this->actingAs($user)->getJson("/api/projects/{$other->slug}/stories")->assertStatus(404);
    }

    public function test_team_member_can_create_a_story(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $response = $this->actingAs($user)->postJson("/api/projects/{$project->slug}/stories", [
            'slug' => '01-first-story',
            'title' => 'First story',
            'description' => 'Body.',
            'acceptance_criteria' => '- works',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.slug', '01-first-story')
            ->assertJsonPath('data.status', UserStoryStatus::BACKLOG)
            ->assertJsonPath('data.created_by', $user->id);
        $this->assertDatabaseHas('user_stories', ['project_id' => $project->id, 'slug' => '01-first-story']);
    }

    public function test_client_is_read_only(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('stakeholder', $project);

        // Can read.
        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/stories/{$story->slug}")->assertStatus(200);

        // Cannot write.
        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/stories", [
            'slug' => 'nope', 'title' => 'Nope',
        ])->assertStatus(403);

        $this->actingAs($user)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", [
            'title' => 'Hijack',
        ])->assertStatus(403);
    }

    public function test_slug_is_unique_per_project_but_reusable_across_projects(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $a->id, 'slug' => '01-dup']);

        $admin = $this->admin();

        // Same slug on the same project is rejected.
        $this->actingAs($admin)->postJson("/api/projects/{$a->slug}/stories", [
            'slug' => '01-dup', 'title' => 'Dup',
        ])->assertStatus(422)->assertJsonValidationErrors('slug');

        // Same slug on a different project is fine.
        $this->actingAs($admin)->postJson("/api/projects/{$b->slug}/stories", [
            'slug' => '01-dup', 'title' => 'Fine',
        ])->assertStatus(201);
    }

    public function test_legal_status_transition_is_accepted(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", [
            'status' => UserStoryStatus::IN_SPRINT,
        ])->assertStatus(200)->assertJsonPath('data.status', UserStoryStatus::IN_SPRINT);
    }

    public function test_illegal_status_transition_is_rejected(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $admin = $this->admin();

        // done -> backlog without reopen is illegal.
        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", [
            'status' => UserStoryStatus::BACKLOG,
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        // With explicit reopen it is allowed.
        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", [
            'status' => UserStoryStatus::BACKLOG,
            'reopen' => true,
        ])->assertStatus(200)->assertJsonPath('data.status', UserStoryStatus::BACKLOG);
    }

    public function test_product_owner_accepts_a_story_in_the_sprint(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::DONE);
    }

    public function test_only_a_story_in_a_sprint_can_be_accepted(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}/accept")
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
    }

    public function test_only_the_product_owner_accepts(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);

        foreach (['developer', 'stakeholder'] as $role) {
            $this->actingAs($this->member($role, $project))
                ->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}/accept")
                ->assertForbidden();
        }
        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
    }

    public function test_a_plain_write_cannot_set_done(): void
    {
        // Done is the product owner's acceptance, reached only through accept.
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", [
            'status' => UserStoryStatus::DONE,
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/stories", [
            'slug' => '99-born-done', 'title' => 'Born done', 'status' => UserStoryStatus::DONE,
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
    }

    public function test_destroy_archives_without_deleting(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $admin = $this->admin();

        $this->actingAs($admin)->deleteJson("/api/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200)->assertJsonPath('data.status', UserStoryStatus::ARCHIVED);

        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::ARCHIVED]);
    }

    public function test_index_exposes_edit_ability_for_a_team_member(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $response = $this->actingAs($user)->getJson("/api/projects/{$project->slug}/stories");

        $response->assertStatus(200)
            ->assertJsonPath('meta.can_create', true)
            ->assertJsonPath('data.0.can.update', true)
            ->assertJsonPath('data.0.can.delete', true);
    }

    public function test_index_marks_a_client_as_read_only(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('stakeholder', $project);

        $response = $this->actingAs($user)->getJson("/api/projects/{$project->slug}/stories");

        $response->assertStatus(200)
            ->assertJsonPath('meta.can_create', false)
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', false);
    }

    public function test_show_exposes_edit_ability(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.can.update', true)
            ->assertJsonPath('data.can.delete', true);
    }
}
