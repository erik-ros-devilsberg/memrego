<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent sprints surface: full CRUD gated by token abilities, reusing the
 * human story-sync + status cascade. Approval stays human-only — there is no
 * approve route and an update to `approved` is rejected.
 */
class SprintControllerTest extends TestCase
{
    use RefreshDatabase;

    // Tokens carry only a project scope now; the $action arg is retained for
    // call-site brevity but no longer shapes the token. What the agent may do is
    // decided by the owner's role (default product-owner).
    private function agentToken(Project $project, string $action = 'read', string $role = 'product-owner'): string
    {
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => $role]);

        return $agent->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_index_returns_project_sprints(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->count(2)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.can');
    }

    public function test_token_scoped_to_another_project_returns_403(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $token = $this->agentToken($a, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$b->slug}/sprints")
            ->assertStatus(403);
    }

    public function test_show_returns_sprint_with_stories(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $sprint->slug)
            ->assertJsonPath('data.stories', []);
    }

    public function test_legacy_tasks_json_is_ignored_on_create_and_update(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        // Tasks are their own resource now; the old checklist field is dropped.
        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/sprints", [
                'slug' => 'legacy', 'name' => 'Legacy',
                'tasks' => [['text' => 'build', 'done' => false]],
            ])
            ->assertStatus(201)
            ->assertJsonMissingPath('data.tasks');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/sprints/legacy", [
                'tasks' => [['text' => 'build', 'done' => true]],
            ])
            ->assertOk()
            ->assertJsonMissingPath('data.tasks');

        $this->assertDatabaseCount('sprint_tasks', 0);
    }

    public function test_store_creates_sprint_and_links_stories(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'product-owner']);
        $token = $agent->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/sprints", [
                'slug' => 'shaped-by-agent',
                'name' => 'Shaped by agent',
                'goal' => 'ship it',
                'stories' => [$story->slug],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'shaped-by-agent')
            ->assertJsonPath('data.status', SprintStatus::PROPOSED)
            ->assertJsonCount(1, 'data.stories');

        $this->assertDatabaseHas('sprints', [
            'project_id' => $project->id,
            'slug' => 'shaped-by-agent',
            'shaped_by' => $agent->id,
        ]);
    }

    public function test_update_changes_status_and_cascades_to_stories(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $sprint->stories()->attach($story->id);
        $token = $this->agentToken($project, 'write');

        // Moving the sprint to done cascades its stories to done — the same
        // behavior the human surface has.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::DONE,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::DONE);

        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::DONE,
        ]);
    }

    public function test_destroy_deletes_the_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->deleteJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('sprints', ['id' => $sprint->id]);
    }

    // --- approval stays human-only -------------------------------------------

    public function test_agent_cannot_approve_via_update(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id,
            'status' => SprintStatus::PROPOSED,
        ]);
        $sprint->stories()->attach($story->id);
        $token = $this->agentToken($project, 'write');

        // Even with full write ability, setting status=approved is rejected so
        // the approval cascade cannot fire from a token.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::APPROVED,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('sprints', [
            'id' => $sprint->id,
            'status' => SprintStatus::PROPOSED,
        ]);
        // The story was not swept into the sprint by a side-effect approval.
        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
    }

    public function test_store_cannot_set_status_approved(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/sprints", [
                'slug' => 'sneaky',
                'name' => 'Sneaky approve',
                'status' => SprintStatus::APPROVED,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_no_approve_route_exists_on_the_agent_surface(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(404);
    }
}
