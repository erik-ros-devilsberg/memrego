<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The project's module tags: an ordered list of names a work package can carry,
 * set by the product owner (human surface; the agent twin is in Agent/).
 */
class ModuleTagsTest extends TestCase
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
        return route('api.projects.module-tags', $project);
    }

    public function test_a_new_project_has_no_module_tags(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('developer', $project))->getJson(route('api.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('data.module_tags', []);
    }

    public function test_product_owner_replaces_the_module_tags(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('product-owner', $project))->putJson($this->url($project), ['items' => ['api', 'sprints']])
            ->assertOk()
            ->assertJsonPath('data.module_tags', ['api', 'sprints']);

        $this->assertSame(['api', 'sprints'], $project->fresh()->module_tags);
    }

    public function test_an_empty_list_clears_them(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api']]);

        $this->actingAs($this->member('product-owner', $project))->putJson($this->url($project), ['items' => []])
            ->assertOk()
            ->assertJsonPath('data.module_tags', []);
    }

    public function test_tags_are_distinct_and_short(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->putJson($this->url($project), ['items' => ['api', 'api']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.1');
        $this->actingAs($owner)->putJson($this->url($project), ['items' => [str_repeat('a', 101)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0');
    }

    public function test_a_developer_cannot_change_them(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('developer', $project))->putJson($this->url($project), ['items' => ['api']])
            ->assertForbidden();
    }

    public function test_a_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($outsider)->putJson($this->url($project), ['items' => ['api']])->assertNotFound();
    }
}
