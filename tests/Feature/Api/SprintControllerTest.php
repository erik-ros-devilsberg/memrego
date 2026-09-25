<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'two_factor_confirmed_at' => now(),
        ]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/sprints")->assertStatus(401);
    }

    public function test_member_sees_only_their_projects_sprints(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->count(2)->create(['project_id' => $project->id]);
        $other = Project::factory()->create();
        Sprint::factory()->create(['project_id' => $other->id]);

        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->actingAs($user)->getJson("/api/projects/{$other->slug}/sprints")->assertStatus(404);
    }

    public function test_index_includes_shaper_name_and_story_count(): void
    {
        $project = Project::factory()->create();
        $shaper = User::factory()->create(['name' => 'Ada Agent']);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'shaped_by' => $shaper->id]);
        $sprint->stories()->attach(UserStory::factory()->count(2)->create(['project_id' => $project->id]));

        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonPath('data.0.shaped_by_name', 'Ada Agent')
            ->assertJsonPath('data.0.stories_count', 2);
    }

    public function test_team_member_can_create_and_shaped_by_is_stamped(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $response = $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'sprint-one',
            'name' => 'Sprint One',
            'goal' => 'Ship it.',
            'acceptance_criteria' => [['text' => 'works', 'done' => false]],
            'stories' => [$story->slug],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.slug', 'sprint-one')
            ->assertJsonPath('data.status', SprintStatus::PROPOSED)
            ->assertJsonPath('data.shaped_by', $user->id);

        $this->assertDatabaseHas('sprint_story', ['user_story_id' => $story->id]);
    }

    public function test_legacy_tasks_json_is_ignored_on_create_and_update(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        // Tasks are their own resource now; the old checklist field is dropped.
        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'sprint-one',
            'name' => 'Sprint One',
            'tasks' => [['text' => 'build', 'done' => false]],
        ])->assertStatus(201)->assertJsonMissingPath('data.tasks');

        $this->actingAs($user)->patchJson("/api/projects/{$project->slug}/sprints/sprint-one", [
            'tasks' => [['text' => 'build', 'done' => true]],
        ])->assertOk()->assertJsonMissingPath('data.tasks');

        $this->assertDatabaseCount('sprint_tasks', 0);
    }

    public function test_client_cannot_create(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'nope', 'name' => 'Nope',
        ])->assertStatus(403);
    }

    public function test_slug_is_unique_per_project(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'dup']);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'dup', 'name' => 'Dup',
        ])->assertStatus(422)->assertJsonValidationErrors('slug');
    }

    public function test_status_must_be_one_of_the_allowed_values(): void
    {
        $project = Project::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 's', 'name' => 'S', 'status' => 'banana',
        ])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_status_can_move_freely_between_allowed_values(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::DONE]);
        $admin = $this->admin();

        // done -> proposed is fine; no transition rules.
        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
            'status' => SprintStatus::PROPOSED,
        ])->assertStatus(200)->assertJsonPath('data.status', SprintStatus::PROPOSED);
    }

    public function test_a_developer_moves_a_sprint_to_review_and_back_without_touching_its_stories(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $developer = $this->member('developer', $project);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}";

        $this->actingAs($developer)->patchJson($url, ['status' => SprintStatus::REVIEW])
            ->assertStatus(200)->assertJsonPath('data.status', SprintStatus::REVIEW);
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);

        // Sent back for more work.
        $this->actingAs($developer)->patchJson($url, ['status' => SprintStatus::IN_PROGRESS])
            ->assertStatus(200)->assertJsonPath('data.status', SprintStatus::IN_PROGRESS);
    }

    public function test_a_plain_write_cannot_set_approved_or_done(): void
    {
        // Both have their own human-only endpoint that records who and when;
        // a plain write would skip that record.
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $admin = $this->admin();

        foreach ([SprintStatus::APPROVED, SprintStatus::DONE] as $status) {
            $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => $status,
            ])->assertStatus(422)->assertJsonValidationErrors('status');

            $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
                'slug' => "new-{$status}", 'name' => 'N', 'status' => $status,
            ])->assertStatus(422)->assertJsonValidationErrors('status');
        }

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id, 'status' => SprintStatus::REVIEW]);
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);
    }

    public function test_token_request_cannot_approve_but_the_same_human_can_via_session(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::PROPOSED]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $sprint->stories()->attach($story->id);

        // Same product-owner human, two ways in. Via a personal access token
        // (an agent) approval is refused...
        $human = $this->member('product-owner', $project);
        $token = $human->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(403);

        // ...but the same human at the dashboard (session) can approve.
        $this->actingAs($human)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::APPROVED)
            ->assertJsonPath('data.approved_by', $human->id);

        // Cascade: the linked story moved to in_sprint.
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);
    }

    public function test_cancel_reverts_stories_to_backlog(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::APPROVED]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $sprint->stories()->attach($story->id);
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::CANCELLED);

        // Even a done story reverts — cascade is a direct set, no reopen flag needed.
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::BACKLOG]);
    }

    public function test_product_owner_signs_off_a_sprint_in_review(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/sign-off")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::DONE)
            ->assertJsonPath('data.signed_off_by', $owner->id);

        $this->assertNotNull($sprint->fresh()->signed_off_at);
        // Cascade: the sprint's stories are done.
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::DONE]);
    }

    public function test_only_a_human_product_owner_can_sign_off(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}/sign-off";

        foreach (['developer', 'stakeholder'] as $role) {
            $this->actingAs($this->member($role, $project))->patchJson($url)->assertStatus(403);
        }

        // A token is an agent, even when it belongs to a product owner or an admin.
        foreach ([$this->member('product-owner', $project), $this->admin()] as $human) {
            $token = $human->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
            $this->withHeader('Authorization', "Bearer {$token}")->patchJson($url)->assertStatus(403);
            $this->app['auth']->forgetGuards();
        }

        $this->assertDatabaseHas('sprints', [
            'id' => $sprint->id,
            'status' => SprintStatus::REVIEW,
            'signed_off_by' => null,
        ]);
    }

    public function test_an_admins_token_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::PROPOSED]);
        $token = $this->admin()->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(403);

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id, 'status' => SprintStatus::PROPOSED]);
    }
}
