<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SanctumAuthTest extends TestCase
{
    use RefreshDatabase;

    // An "agent" is now just a human user holding a scoped token.
    private function agentWithToken(array $abilities): array
    {
        $agent = User::factory()->create();
        $plain = $agent->createToken('test', $abilities)->plainTextToken;

        return [$agent, $plain];
    }

    public function test_whoami_without_token_returns_401(): void
    {
        $this->getJson('/api/whoami')->assertStatus(401);
    }

    public function test_agent_whoami_returns_caller_and_token_abilities(): void
    {
        // Strict separation: a token probes its identity at the agent whoami,
        // not the human one (which is now session-only).
        [$agent, $token] = $this->agentWithToken(['project:devilsberg-os']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/whoami');

        $response->assertStatus(200)
            ->assertJsonPath('email', $agent->email)
            ->assertJsonPath('auth', 'token')
            ->assertJsonPath('abilities', ['project:devilsberg-os'])
            ->assertJsonMissingPath('is_agent');
    }

    public function test_whoami_marks_a_session_authed_human(): void
    {
        $human = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($human)
            ->getJson('/api/whoami')
            ->assertStatus(200)
            ->assertJsonPath('auth', 'session')
            ->assertJsonMissingPath('is_agent');
    }

    public function test_revoked_token_returns_401(): void
    {
        [$agent, $token] = $this->agentWithToken(['project:devilsberg-os']);
        $agent->tokens()->delete();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/whoami')
            ->assertStatus(401);
    }

    public function test_deactivated_agent_tokens_no_longer_authenticate(): void
    {
        [$agent, $token] = $this->agentWithToken(['project:devilsberg-os']);

        // "Deactivate" by deleting tokens — the canonical mechanism this sprint ships.
        $agent->tokens()->delete();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/whoami')
            ->assertStatus(401);
    }

    public function test_session_authed_human_still_reaches_projects_endpoint(): void
    {
        Project::factory()->count(2)->create();
        $admin = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($admin)
            ->getJson('/api/projects')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_agent_token_is_rejected_on_the_human_projects_endpoint(): void
    {
        // Strict separation: a personal access token is confined to /api/agent/v1/*
        // and cannot reach the human dashboard API, whatever its project scope.
        Project::factory()->count(2)->create();
        [$agent, $token] = $this->agentWithToken(['project:devilsberg-os']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/projects')
            ->assertStatus(403);
    }
}
