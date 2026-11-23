<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * A token reaches a project by its id, not its slug: a rename keeps agents
 * working, and a project that later takes an old slug is not reached.
 */
class TokenScopeByIdTest extends TestCase
{
    use RefreshDatabase;

    private function productOwner(Project $project): User
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => 'product-owner']);

        return $user;
    }

    private function mint(User $user, Project $project): string
    {
        $this->actingAs($user);
        $plain = $this->postJson(route('api.projects.tokens.store', $project), ['name' => 'agent', 'password' => 'password'])
            ->assertCreated()
            ->json('data.plain_text_token');
        $this->app['auth']->forgetGuards();

        return $plain;
    }

    public function test_renaming_a_project_keeps_its_tokens_working(): void
    {
        $project = Project::factory()->create(['slug' => 'before']);
        $owner = $this->productOwner($project);
        $token = $this->mint($owner, $project);

        $this->actingAs($owner)
            ->patchJson(route('api.projects.update', $project), ['slug' => 'after'])
            ->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/projects/after/stories')
            ->assertOk();
    }

    public function test_a_project_taking_an_old_slug_is_not_reached(): void
    {
        $project = Project::factory()->create(['slug' => 'old-name']);
        $owner = $this->productOwner($project);
        $token = $this->mint($owner, $project);

        $project->update(['slug' => 'new-name']);
        $squatter = Project::factory()->create(['slug' => 'old-name']);
        $squatter->users()->attach($owner->id, ['role' => 'product-owner']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/agent/v1/projects/old-name/stories')
            ->assertForbidden();
    }

    public function test_whoami_lists_the_projects_by_their_current_slug(): void
    {
        $project = Project::factory()->create(['slug' => 'before']);
        $owner = $this->productOwner($project);
        $token = $this->mint($owner, $project);
        $project->update(['slug' => 'after']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson(route('api.agent.whoami'))
            ->assertOk()
            ->assertJsonPath('projects', ['after']);
    }

    public function test_the_project_token_list_follows_a_rename(): void
    {
        $project = Project::factory()->create(['slug' => 'before']);
        $owner = $this->productOwner($project);
        $this->mint($owner, $project);

        $project->update(['slug' => 'after']);

        $this->actingAs($owner)
            ->getJson(route('api.projects.tokens.index', $project->fresh()))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_the_upgrade_moves_slug_scopes_to_id_scopes(): void
    {
        $a = Project::factory()->create(['slug' => 'alpha']);
        $b = Project::factory()->create(['slug' => 'beta']);
        $owner = User::factory()->create();
        $token = $owner->createToken('agent', ['project:alpha', 'project:beta', 'project:gone'])->accessToken;

        $migration = require database_path('migrations/2026_11_19_100000_scope_tokens_by_project_id.php');
        $migration->up();

        $abilities = PersonalAccessToken::findOrFail($token->id)->abilities;
        $this->assertSame([TokenScope::ability($a), TokenScope::ability($b)], $abilities);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('abilities', 'like', '%alpha%')->count());
    }
}
