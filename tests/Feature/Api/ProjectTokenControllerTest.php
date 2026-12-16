<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /** Mint a project-scoped token for a user, mirroring what the endpoint does. */
    private function tokenFor(User $user, Project $project, string $description = 'a token'): void
    {
        $new = AgentToken::mint($user, 'agent', [$project]);
        $new->accessToken->forceFill(['description' => $description])->save();
    }

    // --- Index / visibility ---

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/tokens")->assertStatus(401);
    }

    public function test_non_member_index_returns_404(): void
    {
        $project = Project::factory()->create();
        $outsider = $this->member('product-owner', Project::factory()->create());

        $this->actingAs($outsider)
            ->getJson("/api/projects/{$project->slug}/tokens")
            ->assertStatus(404);
    }

    public function test_developer_sees_only_their_own_tokens(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $this->tokenFor($developer, $project, 'mine');
        $this->tokenFor($other, $project, 'theirs');

        $response = $this->actingAs($developer)
            ->getJson("/api/projects/{$project->slug}/tokens");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'description', 'owner' => ['id', 'name', 'email'], 'created_at', 'expires_at', 'last_used_at', 'can' => ['revoke']]],
                'meta' => ['can_link'],
            ]);

        $descriptions = collect($response->json('data'))->pluck('description');
        $this->assertTrue($descriptions->contains('mine'));
        $this->assertFalse($descriptions->contains('theirs'));
    }

    public function test_product_owner_sees_all_project_tokens(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $developer = $this->member('developer', $project);
        $this->tokenFor($owner, $project, 'owner-token');
        $this->tokenFor($developer, $project, 'dev-token');

        $response = $this->actingAs($owner)
            ->getJson("/api/projects/{$project->slug}/tokens");

        $response->assertOk();
        $descriptions = collect($response->json('data'))->pluck('description');
        $this->assertTrue($descriptions->contains('owner-token'));
        $this->assertTrue($descriptions->contains('dev-token'));
    }

    public function test_index_excludes_tokens_scoped_to_other_projects(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $owner->projects()->attach($other->id, ['role' => 'product-owner']);
        $this->tokenFor($owner, $project, 'this-project');
        $this->tokenFor($owner, $other, 'other-project');

        $response = $this->actingAs($owner)
            ->getJson("/api/projects/{$project->slug}/tokens");

        $descriptions = collect($response->json('data'))->pluck('description');
        $this->assertTrue($descriptions->contains('this-project'));
        $this->assertFalse($descriptions->contains('other-project'));
    }

    // --- Taking a token off the project ---

    public function test_a_token_from_another_project_is_not_removable_here(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $stranger = $this->member('developer', $other);
        $this->tokenFor($stranger, $other);
        $token = $stranger->tokens()->first();

        // The token isn't scoped to {project}, so it isn't part of this list — 404.
        $this->actingAs($owner)
            ->deleteJson("/api/projects/{$project->slug}/tokens/{$token->id}")
            ->assertStatus(404);
    }

    public function test_a_revoked_token_is_rejected_on_the_agent_surface(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $plain = AgentToken::mint($developer, 'agent', [$project])->plainTextToken;
        $tokenId = $developer->tokens()->first()->id;

        // The token works before revocation.
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertOk();

        // Revoke it through the dashboard.
        $this->actingAs($developer)
            ->deleteJson("/api/tokens/{$tokenId}")
            ->assertNoContent();

        // Drop the session user that actingAs resolved, so the next request
        // authenticates purely by the (now revoked) bearer token.
        $this->app['auth']->forgetGuards();

        // Now the same bearer token is rejected.
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertStatus(401);
    }

    public function test_a_new_token_has_a_human_send_the_sprint_to_review(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $this->tokenFor($developer, $project);

        $this->actingAs($developer)->getJson("/api/projects/{$project->slug}/tokens")
            ->assertOk()
            ->assertJsonPath('data.0.human_sends_to_review', true)
            ->assertJsonPath('data.0.can.configure', true);
    }

    public function test_the_owner_turns_human_sends_to_review_off_and_on(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $this->tokenFor($developer, $project);
        $token = $developer->tokens()->first();
        $url = "/api/projects/{$project->slug}/tokens/{$token->id}";

        $this->actingAs($developer)->patchJson($url, ['human_sends_to_review' => false])
            ->assertOk()
            ->assertJsonPath('data.human_sends_to_review', false);
        $this->assertFalse(TokenScope::humanSendsToReview($token, $project));

        $this->actingAs($developer)->patchJson($url, ['human_sends_to_review' => true])->assertOk();
        $this->assertTrue(TokenScope::humanSendsToReview($token, $project));

        $this->actingAs($developer)->patchJson($url, ['human_sends_to_review' => 'maybe'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('human_sends_to_review');
    }

    public function test_only_the_owner_changes_human_sends_to_review(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $this->tokenFor($developer, $project);
        $token = $developer->tokens()->first();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/tokens")
            ->assertJsonPath('data.0.can.configure', false);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}/tokens/{$token->id}", ['human_sends_to_review' => false])
            ->assertForbidden();
        $this->assertTrue(TokenScope::humanSendsToReview($token, $project));
    }

    public function test_a_token_from_another_project_is_not_configurable_here(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $other->users()->attach($developer->id, ['role' => 'developer']);
        $this->tokenFor($developer, $other);
        $token = $developer->tokens()->first();

        $this->actingAs($developer)
            ->patchJson("/api/projects/{$project->slug}/tokens/{$token->id}", ['human_sends_to_review' => false])
            ->assertNotFound();
    }

    public function test_agent_whoami_reports_the_setting(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $plain = AgentToken::mint($developer, 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$plain}")->getJson('/api/agent/v1/whoami')
            ->assertOk()
            ->assertJsonPath('human_sends_to_review', true);
    }
}
