<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectControllerTest extends TestCase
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

    public function test_index_unauthenticated_returns_401(): void
    {
        Project::factory()->create();

        $this->getJson('/api/projects')->assertStatus(401);
    }

    public function test_admin_index_returns_all_projects(): void
    {
        Project::factory()->count(3)->create();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->getJson('/api/projects');

        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_index_returns_the_shape_the_dashboard_consumes(): void
    {
        Project::factory()->create([
            'slug' => 'shape-check',
            'kind' => 'brand',
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin())->getJson('/api/projects');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    ['id', 'slug', 'name', 'description', 'kind', 'status', 'repo_url', 'config', 'created_at', 'updated_at'],
                ],
            ]);
    }

    public function test_team_member_only_sees_attached_projects(): void
    {
        $mine = Project::factory()->create();
        Project::factory()->count(2)->create();

        $user = $this->member('product-owner', $mine);

        $response = $this->actingAs($user)->getJson('/api/projects');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame($mine->slug, $data[0]['slug']);
    }

    public function test_client_only_sees_attached_projects(): void
    {
        $mine = Project::factory()->create();
        Project::factory()->count(2)->create();

        $user = $this->member('stakeholder', $mine);

        $response = $this->actingAs($user)->getJson('/api/projects');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_non_attached_show_returns_404(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->getJson("/api/projects/{$other->slug}")
            ->assertStatus(404);
    }

    public function test_admin_show_works_for_any_project(): void
    {
        $project = Project::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->getJson("/api/projects/{$project->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $project->slug);
    }

    public function test_admin_can_create(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/projects', [
            'slug' => 'new-project',
            'name' => 'New Project',
            'kind' => 'brand',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('projects', ['slug' => 'new-project']);
    }

    public function test_non_admin_create_returns_403(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->postJson('/api/projects', [
            'slug' => 'not-allowed',
            'name' => 'Not allowed',
            'kind' => 'brand',
        ])->assertStatus(403);
    }

    public function test_team_member_can_update(): void
    {
        $project = Project::factory()->create(['name' => 'Old']);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->patchJson("/api/projects/{$project->slug}", ['name' => 'New'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'New');
    }

    public function test_client_cannot_update(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $this->actingAs($user)
            ->patchJson("/api/projects/{$project->slug}", ['name' => 'Hijack'])
            ->assertStatus(403);
    }

    public function test_admin_destroy_archives_without_deleting(): void
    {
        $project = Project::factory()->create(['status' => 'active']);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->deleteJson("/api/projects/{$project->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'archived']);
    }

    public function test_non_admin_cannot_destroy(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->deleteJson("/api/projects/{$project->slug}")
            ->assertStatus(403);
    }
}
