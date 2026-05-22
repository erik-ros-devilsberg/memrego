<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_make_agent_creates_an_agent_user(): void
    {
        $this->artisan('make:agent', [
            'email' => 'agent@devilsberg.com',
        ])->assertSuccessful();

        $user = User::where('email', 'agent@devilsberg.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->is_agent);
        $this->assertFalse($user->is_admin);
        $this->assertNull($user->password);
    }

    public function test_make_agent_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('make:agent', ['email' => 'taken@example.com'])->assertFailed();
    }

    public function test_make_agent_rejects_invalid_email(): void
    {
        $this->artisan('make:agent', ['email' => 'nope'])->assertFailed();
    }

    public function test_issue_token_creates_a_personal_access_token_with_abilities(): void
    {
        $agent = User::factory()->create([
            'email' => 'agent@devilsberg.com',
            'is_agent' => true,
        ]);

        $this->artisan('agent:token', [
            'email' => 'agent@devilsberg.com',
            '--name' => 'devops',
            '--ability' => ['project:devilsberg-os:stories:read'],
        ])->assertSuccessful();

        $this->assertCount(1, $agent->tokens()->get());
        $token = $agent->tokens()->first();
        $this->assertSame('devops', $token->name);
        $this->assertSame(['project:devilsberg-os:stories:read'], $token->abilities);
    }

    public function test_issue_token_refuses_non_agent(): void
    {
        User::factory()->create([
            'email' => 'human@devilsberg.com',
            'is_agent' => false,
        ]);

        $this->artisan('agent:token', ['email' => 'human@devilsberg.com'])->assertFailed();
    }

    public function test_issue_token_refuses_unknown_email(): void
    {
        $this->artisan('agent:token', ['email' => 'nobody@devilsberg.com'])->assertFailed();
    }
}
