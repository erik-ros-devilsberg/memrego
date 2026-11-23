<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Strict two-way separation (story 22 part 2): personal access tokens live only
 * under /api/agent/v1/*, and the human dashboard API is session-only. Neither
 * mechanism may reach the other's surface.
 */
class AuthSeparationTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user, array $abilities): string
    {
        return $user->createToken('agent', $abilities)->plainTextToken;
    }

    private function sessionHuman(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    // --- session (human) cannot reach the agent surface -----------------------

    public function test_session_request_to_agent_whoami_is_rejected(): void
    {
        $this->actingAs($this->sessionHuman())
            ->getJson('/api/agent/v1/whoami')
            ->assertStatus(403);
    }

    public function test_session_request_to_agent_stories_is_rejected(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->sessionHuman())
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertStatus(403);
    }

    // --- token (agent) cannot reach the human surface -------------------------

    public function test_token_request_to_human_whoami_is_rejected(): void
    {
        $project = Project::factory()->create();
        $token = $this->tokenFor(User::factory()->create(), ["project:{$project->id}"]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/whoami')
            ->assertStatus(403);
    }

    public function test_agent_token_to_human_projects_is_rejected(): void
    {
        $project = Project::factory()->create();
        Project::factory()->create();
        $token = $this->tokenFor(User::factory()->create(), ["project:{$project->id}"]);

        // A personal access token is confined to the agent surface and cannot
        // list projects on the human API, whatever its project scope.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/projects')
            ->assertStatus(403);
    }

    public function test_scoped_token_to_human_stories_is_rejected(): void
    {
        $project = Project::factory()->create();
        $token = $this->tokenFor(User::factory()->create(), ["project:{$project->id}"]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/projects/{$project->slug}/stories")
            ->assertStatus(403);
    }

    // --- the agent whoami probe itself ---------------------------------------

    public function test_agent_whoami_returns_identity_and_abilities(): void
    {
        $agent = User::factory()->create();
        $token = $this->tokenFor($agent, ['project:devilsberg-os']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/whoami')
            ->assertStatus(200)
            ->assertJsonPath('id', $agent->id)
            ->assertJsonPath('name', $agent->name)
            ->assertJsonPath('auth', 'token')
            ->assertJsonPath('abilities', ['project:devilsberg-os']);
    }

    public function test_agent_whoami_without_token_returns_401(): void
    {
        $this->getJson('/api/agent/v1/whoami')->assertStatus(401);
    }
}
