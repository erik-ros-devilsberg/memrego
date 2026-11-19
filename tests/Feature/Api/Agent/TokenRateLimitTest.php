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
}
