<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent API is rate-limited per token: a runaway agent gets 429s, and its
 * human's other tokens are not affected.
 */
class TokenRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_token_past_its_limit_gets_429_and_another_token_does_not(): void
    {
        config(['sanctum.agent_rate_limit' => 3]);
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        $runaway = AgentToken::mint($user, 'runaway', [$project])->plainTextToken;
        $calm = AgentToken::mint($user, 'calm', [$project])->plainTextToken;

        for ($i = 0; $i < 3; $i++) {
            $this->withHeader('Authorization', "Bearer {$runaway}")->getJson(route('api.agent.whoami'))->assertOk();
            $this->app['auth']->forgetGuards();
        }

        $this->withHeader('Authorization', "Bearer {$runaway}")
            ->getJson(route('api.agent.whoami'))
            ->assertTooManyRequests();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$calm}")
            ->getJson(route('api.agent.whoami'))
            ->assertOk();
    }

    public function test_a_project_at_its_limit_does_not_slow_the_token_on_another_project(): void
    {
        config(['sanctum.agent_rate_limit' => 3]);
        [$busy, $quiet, $outside] = Project::factory()->count(3)->create()->all();
        $user = User::factory()->create();
        foreach ([$busy, $quiet, $outside] as $project) {
            $project->users()->attach($user->id, ['role' => 'developer']);
        }
        $token = AgentToken::mint($user, 'agent', [$busy, $quiet])->plainTextToken;

        $get = function (string $path) use ($token) {
            $this->app['auth']->forgetGuards();

            return $this->withHeader('Authorization', "Bearer {$token}")->getJson("/api/agent/v1/{$path}");
        };

        for ($i = 0; $i < 3; $i++) {
            $get("projects/{$busy->slug}/stories")->assertOk();
        }
        $get("projects/{$busy->slug}/stories")->assertTooManyRequests();
        $get("projects/{$quiet->slug}/stories")->assertOk();

        // A project the token does not reach, real or made up, has no budget of
        // its own: those calls count together with the ones without a project.
        $get("projects/{$outside->slug}/stories")->assertForbidden();
        $this->assertNotSame(429, $get('projects/made-up-1/stories')->status());
        $get('whoami')->assertOk();
        $get('projects/made-up-2/stories')->assertTooManyRequests();
    }
}
