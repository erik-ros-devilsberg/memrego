<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The project's Definition of Done: one ordered list the whole Scrum Team owns.
 * Product owners and developers edit it (human and agent surfaces), stakeholders
 * read it; every sprint shows it.
 */
class DefinitionOfDoneTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(Project $project): string
    {
        return route('api.projects.definition-of-done', $project);
    }

    public function test_a_new_project_has_an_empty_definition_of_done(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('developer', $project);

        $this->actingAs($user)->getJson(route('api.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', []);
    }

    public function test_product_owner_replaces_the_definition_of_done(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->putJson($this->url($project), ['items' => ['Tests pass', 'Docs updated']])
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', ['Tests pass', 'Docs updated']);

        $this->assertSame(['Tests pass', 'Docs updated'], $project->fresh()->definition_of_done);
    }

    public function test_an_empty_list_clears_it(): void
    {
        $project = Project::factory()->create(['definition_of_done' => ['Tests pass']]);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->putJson($this->url($project), ['items' => []])
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', []);
    }

    public function test_admin_may_replace_it(): void
    {
        $project = Project::factory()->create();
        $admin = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($admin)->putJson($this->url($project), ['items' => ['Reviewed']])->assertOk();
    }

    public function test_developer_replaces_it(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);

        $this->actingAs($developer)->putJson($this->url($project), ['items' => ['Reviewed']])
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', ['Reviewed']);
    }

    public function test_stakeholder_is_forbidden(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('stakeholder', $project))
            ->putJson($this->url($project), ['items' => ['Nope']])
            ->assertForbidden();

        $this->assertSame([], $project->fresh()->definition_of_done);
    }

    public function test_a_developer_edits_it_but_no_other_setting(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);

        $this->actingAs($developer)->getJson(route('api.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('data.can.update', false)
            ->assertJsonPath('data.can.edit_definition_of_done', true);
        $this->actingAs($developer)->patchJson(route('api.projects.update', $project), ['name' => 'Renamed'])
            ->assertForbidden();
    }

    public function test_the_can_flag_follows_the_role(): void
    {
        $project = Project::factory()->create();

        foreach (['product-owner' => true, 'developer' => true, 'stakeholder' => false] as $role => $can) {
            $this->actingAs($this->member($role, $project))->getJson(route('api.projects.show', $project))
                ->assertJsonPath('data.can.edit_definition_of_done', $can);
        }
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($outsider)->putJson($this->url($project), ['items' => ['Nope']])->assertNotFound();
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();

        $this->putJson($this->url($project), ['items' => ['Nope']])->assertUnauthorized();
    }

    public function test_items_must_be_a_list_of_non_empty_strings(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->putJson($this->url($project), [])
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->actingAs($owner)->putJson($this->url($project), ['items' => ['']])
            ->assertStatus(422)->assertJsonValidationErrors('items.0');
    }

    public function test_the_dashboard_reads_the_definition_of_done_from_the_project_not_the_sprint(): void
    {
        $project = Project::factory()->create(['definition_of_done' => ['Tests pass']]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $user = $this->member('developer', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}")
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', ['Tests pass']);
        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertOk()
            ->assertJsonMissingPath('data.definition_of_done');
    }

    public function test_the_agent_sprint_show_carries_the_definition_of_done(): void
    {
        $project = Project::factory()->create(['definition_of_done' => ['Tests pass']]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $agent = $this->member('developer', $project);
        $token = AgentToken::mint($agent, 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertOk()
            ->assertJsonPath('data.definition_of_done', ['Tests pass']);
    }

    private function agent(string $role, Project $project): self
    {
        $this->app['auth']->forgetGuards();
        $token = AgentToken::mint($this->member($role, $project), 'agent', [$project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_an_agent_reads_it(): void
    {
        $project = Project::factory()->create(['definition_of_done' => ['Tests pass']]);

        $this->agent('stakeholder', $project)->getJson("/api/agent/v1/projects/{$project->slug}/definition-of-done")
            ->assertOk()
            ->assertJsonPath('data', ['Tests pass']);
    }

    public function test_a_developers_agent_replaces_it_and_a_stakeholders_may_not(): void
    {
        $project = Project::factory()->create();
        $url = "/api/agent/v1/projects/{$project->slug}/definition-of-done";

        $this->agent('developer', $project)->putJson($url, ['items' => ['Tests pass', 'Docs updated']])
            ->assertOk()
            ->assertJsonPath('data', ['Tests pass', 'Docs updated']);
        $this->agent('stakeholder', $project)->putJson($url, ['items' => ['Nope']])
            ->assertForbidden();

        $this->assertSame(['Tests pass', 'Docs updated'], $project->fresh()->definition_of_done);
    }

    public function test_a_token_for_another_project_is_forbidden(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();

        $this->agent('developer', $other)->putJson("/api/agent/v1/projects/{$project->slug}/definition-of-done", ['items' => ['Nope']])
            ->assertForbidden();
    }
}
