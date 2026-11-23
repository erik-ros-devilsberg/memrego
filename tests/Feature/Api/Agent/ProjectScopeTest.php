<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint: Collapse Agent Tokens to a Project Scope.
 *
 * A token carries only a project scope — one `project:<id>` per project its
 * issuer selected. The agent surface admits a request only when the URL's
 * project is in that scope; WHAT the agent may do there is decided separately by
 * the owner's live role (OwnerAuthorizationTest). Here we pin the scope half:
 * an out-of-scope project is refused even when the owner is a full member of it.
 */
class ProjectScopeTest extends TestCase
{
    use RefreshDatabase;

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_in_scope_project_is_reachable(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        $owner = User::factory()->create();
        $project->users()->attach($owner->id, ['role' => 'product-owner']);
        $token = $owner->createToken('agent', ["project:{$project->id}"])->plainTextToken;

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertStatus(200);
    }

    public function test_out_of_scope_project_is_refused_even_for_a_member(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $owner = User::factory()->create();
        // The owner is a full product-owner on BOTH projects...
        $a->users()->attach($owner->id, ['role' => 'product-owner']);
        $b->users()->attach($owner->id, ['role' => 'product-owner']);
        // ...but this token is scoped to A only.
        $token = $owner->createToken('agent', ["project:{$a->id}"])->plainTextToken;

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$b->slug}/stories")
            ->assertStatus(403);
    }

    public function test_a_token_scoped_to_multiple_projects_reaches_each(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $owner = User::factory()->create();
        $a->users()->attach($owner->id, ['role' => 'product-owner']);
        $b->users()->attach($owner->id, ['role' => 'product-owner']);
        $token = $owner->createToken('agent', ["project:{$a->id}", "project:{$b->id}"])->plainTextToken;

        $this->asAgent($token)->getJson("/api/agent/v1/projects/{$a->slug}/stories")->assertStatus(200);
        $this->asAgent($token)->getJson("/api/agent/v1/projects/{$b->slug}/stories")->assertStatus(200);
    }
}
