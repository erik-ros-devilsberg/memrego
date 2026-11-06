<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Agents read a project's repositories, to name one on a work package. Writing
 * them is for the dashboard.
 */
class RepositoriesTest extends TestCase
{
    use RefreshDatabase;

    private function asAgent(string $role, Project $project): self
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $this->withHeader('Authorization', 'Bearer '.$user->createToken('agent', ["project:{$project->slug}"])->plainTextToken);
    }

    public function test_any_member_reads_them_by_name(): void
    {
        $project = Project::factory()->create();
        Repository::factory()->for($project)->create(['name' => 'web']);
        Repository::factory()->for($project)->create(['name' => 'api', 'url' => 'git@example.com:a/api.git', 'default_branch' => 'trunk']);
        Repository::factory()->create(['name' => 'elsewhere']);

        $this->asAgent('stakeholder', $project)->getJson("/api/agent/projects/{$project->slug}/repositories")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'api')
            ->assertJsonPath('data.0.url', 'git@example.com:a/api.git')
            ->assertJsonPath('data.0.default_branch', 'trunk')
            ->assertJsonPath('data.1.name', 'web');
    }

    public function test_a_token_for_another_project_is_refused(): void
    {
        $project = Project::factory()->create();

        $this->asAgent('developer', Project::factory()->create())->getJson("/api/agent/projects/{$project->slug}/repositories")
            ->assertForbidden();
    }

    public function test_an_agent_cannot_write_them(): void
    {
        $project = Project::factory()->create();

        $this->asAgent('product-owner', $project)->postJson("/api/agent/projects/{$project->slug}/repositories", ['name' => 'api'])
            ->assertStatus(405);
    }
}
