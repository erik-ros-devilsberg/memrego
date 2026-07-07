<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent user-stories surface: full CRUD gated purely by token abilities,
 * blanket project-wide reads, lean payloads (no dashboard `can` blocks).
 */
class UserStoryControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A token whose owner holds the given role on the project (product-owner by
     * default — full authority). Authorization on the agent surface is the
     * owner's own, so the owner must be a member for the token to reach anything;
     * cross-cutting role rules live in OwnerAuthorizationTest.
     */
    private function agentToken(Project $project, string $action, string $role = 'product-owner'): string
    {
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => $role]);

        return $agent->createToken('agent', ["project:{$project->slug}:stories:{$action}"])->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_index_returns_whole_backlog_regardless_of_owner(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->count(3)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_index_payload_is_lean(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(200)
            ->assertJsonMissingPath('data.0.can')
            ->assertJsonMissingPath('meta.can_create');
    }

    public function test_missing_ability_returns_403(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        // A token with no stories ability at all.
        $token = $agent->createToken('agent', ["project:{$project->slug}:sprints:read"])->plainTextToken;

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(403);
    }

    public function test_token_scoped_to_another_project_returns_403(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $token = $this->agentToken($a, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$b->slug}/stories")
            ->assertStatus(403);
    }

    public function test_show_returns_a_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $story->slug);
    }

    public function test_read_token_cannot_write(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'new-story',
                'title' => 'New story',
            ])
            ->assertStatus(403);
    }

    public function test_store_creates_a_story(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'shaped-by-agent',
                'title' => 'Shaped by agent',
                'description' => 'body',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'shaped-by-agent')
            ->assertJsonMissingPath('data.can');

        $this->assertDatabaseHas('user_stories', [
            'project_id' => $project->id,
            'slug' => 'shaped-by-agent',
        ]);
    }

    public function test_update_changes_fields(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'title' => 'Old']);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/stories/{$story->slug}", [
                'title' => 'New title',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'New title');
    }

    public function test_destroy_archives_the_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->deleteJson("/api/agent/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200);

        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::ARCHIVED,
        ]);
    }

    public function test_wildcard_token_satisfies_every_action(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        // Wildcard clears the ability gate; the owner still needs the role that
        // permits the action (here, a product owner with full CRUD).
        $owner = User::factory()->create();
        $project->users()->attach($owner->id, ['role' => 'product-owner']);
        $token = $owner->createToken('admin-agent', ['*'])->plainTextToken;

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(200);

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'via-wildcard',
                'title' => 'Via wildcard',
            ])
            ->assertStatus(201);
    }
}
