<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every API response names the hub plugin version this server ships with
 * (`X-Hub-Plugin-Version`, from plugins/hub/.claude-plugin/plugin.json), so an
 * older CLI can warn, also on a 404 for a path the API no longer has.
 */
class PluginVersionHeaderTest extends TestCase
{
    use RefreshDatabase;

    private function shipped(): string
    {
        return json_decode((string) file_get_contents(base_path('plugins/hub/.claude-plugin/plugin.json')), true)['version'];
    }

    public function test_an_agent_response_names_the_plugin_version(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        $token = AgentToken::mint($user, 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/whoami')
            ->assertOk()
            ->assertHeader('X-Hub-Plugin-Version', $this->shipped());
    }

    public function test_a_404_on_a_path_the_api_no_longer_has_names_it_too(): void
    {
        $this->getJson('/api/agent/whoami')->assertNotFound()->assertHeader('X-Hub-Plugin-Version', $this->shipped());
    }

    public function test_an_unauthenticated_agent_call_names_it(): void
    {
        $this->getJson('/api/agent/v1/whoami')->assertUnauthorized()->assertHeader('X-Hub-Plugin-Version', $this->shipped());
    }

    public function test_pages_outside_the_api_do_not_carry_it(): void
    {
        $this->withoutVite();
        $this->get('/login')->assertOk()->assertHeaderMissing('X-Hub-Plugin-Version');
    }
}
