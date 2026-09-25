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

    public function test_marking_done_cascades_stories_to_done(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
            'status' => SprintStatus::DONE,
        ])->assertStatus(200);

        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::DONE]);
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
}
