<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Agent tokens expire one year after minting and carry the `memrego_` prefix,
 * so a leaked one stops working and secret scanners can spot it.
 */
class TokenLifetimeTest extends TestCase
{
    use RefreshDatabase;

    private function member(Project $project): User
    {
        $user = User::factory()->create(['email' => 'dev@example.com', 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => 'developer']);

        return $user;
    }

    public function test_a_dashboard_token_expires_in_a_year_and_carries_the_prefix(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create();
        $user = $this->member($project);

        $plain = $this->actingAs($user)
            ->postJson(route('api.tokens.store'), ['name' => 'agent', 'password' => 'password', 'projects' => [$project->slug]])
            ->assertCreated()
            ->json('data.plain_text_token');

        $this->assertMatchesRegularExpression('/^\d+\|memrego_/', $plain);
        $token = PersonalAccessToken::findToken($plain);
        $this->assertNotNull($token);
        $this->assertTrue($token->expires_at?->equalTo(now()->addYear()));
    }

    public function test_a_cli_token_expires_in_a_year_and_carries_the_prefix(): void
    {
        $this->freezeSecond();
        $project = Project::factory()->create(['slug' => 'alpha']);
        $user = $this->member($project);

        $this->artisan('agent:token', ['email' => 'dev@example.com', '--project' => ['alpha']])
            ->expectsOutputToContain('memrego_')
            ->assertSuccessful();

        $this->assertTrue($user->tokens()->firstOrFail()->expires_at?->equalTo(now()->addYear()));
    }

    public function test_an_expired_token_is_refused(): void
    {
        $project = Project::factory()->create();
        $user = $this->member($project);
        $plain = $this->actingAs($user)
            ->postJson(route('api.tokens.store'), ['name' => 'agent', 'password' => 'password', 'projects' => [$project->slug]])
            ->json('data.plain_text_token');
        $this->app['auth']->forgetGuards();

        $this->travel(366)->days();

        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson(route('api.agent.whoami'))
            ->assertUnauthorized();
    }

    public function test_the_upgrade_gives_tokens_without_expiry_a_year(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $open = $user->createToken('old')->accessToken;
        $dated = $user->createToken('dated', ['*'], now()->addMonth())->accessToken;

        $migration = require database_path('migrations/2026_11_19_110000_expire_agent_tokens.php');
        $migration->up();

        $this->assertTrue(PersonalAccessToken::findOrFail($open->id)->expires_at?->equalTo(now()->addYear()));
        $this->assertTrue(PersonalAccessToken::findOrFail($dated->id)->expires_at?->equalTo(now()->addMonth()));
        $this->assertSame(0, DB::table('personal_access_tokens')->whereNull('expires_at')->count());
    }
}
