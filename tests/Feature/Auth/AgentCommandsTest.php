<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AgentCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_make_agent_command_no_longer_exists(): void
    {
        // Agents are no longer accounts — there is nothing to create.
        $this->assertArrayNotHasKey('make:agent', Artisan::all());
    }

    public function test_issue_token_creates_a_scoped_token_for_a_human_user(): void
    {
        $human = User::factory()->create(['email' => 'owner@devilsberg.com']);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--name' => 'devilsberg-os',
            '--ability' => ['project:devilsberg-os:stories:read'],
        ])->assertSuccessful();

        $this->assertCount(1, $human->tokens()->get());
        $token = $human->tokens()->first();
        $this->assertSame('devilsberg-os', $token->name);
        $this->assertSame(['project:devilsberg-os:stories:read'], $token->abilities);
    }

    public function test_issue_token_refuses_unknown_email(): void
    {
        $this->artisan('agent:token', ['email' => 'nobody@devilsberg.com'])->assertFailed();
    }
}
