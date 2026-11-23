<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent API is versioned: it lives under /api/agent/v1, and the old
 * unversioned paths are gone (no alias).
 */
class AgentApiVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_agent_api_lives_under_v1_only(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        $token = AgentToken::mint($user, 'agent', [$project])->plainTextToken;
        $agent = $this->withHeader('Authorization', "Bearer {$token}");

        $this->assertSame('/api/agent/v1/whoami', route('api.agent.whoami', [], false));
        $agent->getJson('/api/agent/v1/whoami')->assertOk()->assertJsonPath('auth', 'token');
        $agent->getJson("/api/agent/v1/projects/{$project->slug}/stories")->assertOk();

        $agent->getJson('/api/agent/whoami')->assertNotFound();
        $agent->getJson("/api/agent/projects/{$project->slug}/stories")->assertNotFound();
    }
}
