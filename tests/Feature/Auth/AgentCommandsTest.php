<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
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

    public function test_issue_token_refuses_unknown_email(): void
    {
        $this->artisan('agent:token', [
            'email' => 'nobody@devilsberg.com',
            '--project' => ['anything'],
        ])->assertFailed();
    }

    public function test_issue_token_scopes_to_a_selected_project(): void
    {
        $project = Project::factory()->create(['slug' => 'devilsberg-os']);
        $human = User::factory()->create(['email' => 'owner@devilsberg.com']);
        $project->users()->attach($human->id, ['role' => 'developer']);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--name' => 'devilsberg-os',
            '--project' => ['devilsberg-os'],
        ])->assertSuccessful();

        $token = $human->tokens()->first();
        $this->assertNotNull($token);
        $this->assertSame('devilsberg-os', $token->name);
        // Scope only — no resource/action abilities, no wildcard.
        $this->assertSame(["project:{$project->id}"], $token->abilities);
    }

    public function test_issue_token_rejects_a_project_the_owner_has_no_role_on(): void
    {
        $reachable = Project::factory()->create(['slug' => 'reachable']);
        Project::factory()->create(['slug' => 'forbidden']);
        $human = User::factory()->create(['email' => 'owner@devilsberg.com']);
        $reachable->users()->attach($human->id, ['role' => 'product-owner']);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--project' => ['forbidden'],
        ])->assertFailed();

        // No token is minted when any requested project is out of the owner's reach.
        $this->assertCount(0, $human->tokens()->get());
    }

    public function test_issue_token_rejects_a_wildcard_project(): void
    {
        $human = User::factory()->create(['email' => 'owner@devilsberg.com', 'is_admin' => true]);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--project' => ['*'],
        ])->assertFailed();

        $this->assertCount(0, $human->tokens()->get());
    }

    public function test_issue_token_requires_at_least_one_project(): void
    {
        $human = User::factory()->create(['email' => 'owner@devilsberg.com', 'is_admin' => true]);

        $this->artisan('agent:token', ['email' => 'owner@devilsberg.com'])->assertFailed();

        $this->assertCount(0, $human->tokens()->get());
    }

    public function test_issue_token_rejects_a_nonexistent_project(): void
    {
        $human = User::factory()->create(['email' => 'owner@devilsberg.com', 'is_admin' => true]);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--project' => ['ghost'],
        ])->assertFailed();

        $this->assertCount(0, $human->tokens()->get());
    }

    public function test_all_scopes_to_the_owners_current_memberships(): void
    {
        $alpha = Project::factory()->create(['slug' => 'alpha']);
        $beta = Project::factory()->create(['slug' => 'beta']);
        Project::factory()->create(['slug' => 'gamma']); // the owner is not a member
        $human = User::factory()->create(['email' => 'owner@devilsberg.com']);
        $alpha->users()->attach($human->id, ['role' => 'developer']);
        $beta->users()->attach($human->id, ['role' => 'stakeholder']);

        $this->artisan('agent:token', [
            'email' => 'owner@devilsberg.com',
            '--all' => true,
        ])->assertSuccessful();

        $abilities = $human->tokens()->first()->abilities;
        sort($abilities);
        $this->assertSame(["project:{$alpha->id}", "project:{$beta->id}"], $abilities);
    }

    public function test_admin_may_scope_to_any_project(): void
    {
        $project = Project::factory()->create(['slug' => 'devilsberg-os']);
        // Admin holds no pivot membership, yet reaches every project.
        $admin = User::factory()->create(['email' => 'admin@devilsberg.com', 'is_admin' => true]);

        $this->artisan('agent:token', [
            'email' => 'admin@devilsberg.com',
            '--project' => ['devilsberg-os'],
        ])->assertSuccessful();

        $this->assertSame(["project:{$project->id}"], $admin->tokens()->first()->abilities);
    }
}
