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
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin())->getJson('/api/projects');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    ['id', 'slug', 'name', 'description', 'status', 'repo_url', 'config', 'created_at', 'updated_at'],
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
        // No `kind` in the payload — the field was removed in story 21.
        $response = $this->actingAs($this->admin())->postJson('/api/projects', [
            'slug' => 'new-project',
            'name' => 'New Project',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('projects', ['slug' => 'new-project']);
    }

    public function test_create_attaches_the_creating_admin_as_product_owner(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson('/api/projects', [
            'slug' => 'owned-on-create',
            'name' => 'Owned On Create',
        ]);

        $response->assertStatus(201);

        // The creator can immediately run the project — a product-owner pivot
        // row is written so they hold update rights without a second step.
        $project = Project::where('slug', 'owned-on-create')->first();
        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $admin->id,
            'role' => 'product-owner',
        ]);
        $response->assertJsonPath('data.can.update', true);
    }

    public function test_create_persists_goals_and_priorities(): void
    {
        $this->actingAs($this->admin())->postJson('/api/projects', [
            'slug' => 'framed-on-create',
            'name' => 'Framed On Create',
            'goals' => 'Ship it.',
            'priorities' => 'MVP first.',
        ])->assertStatus(201)
            ->assertJsonPath('data.goals', 'Ship it.')
            ->assertJsonPath('data.priorities', 'MVP first.');

        $this->assertDatabaseHas('projects', [
            'slug' => 'framed-on-create',
            'goals' => 'Ship it.',
            'priorities' => 'MVP first.',
        ]);
    }

    public function test_non_admin_create_returns_403(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->postJson('/api/projects', [
            'slug' => 'not-allowed',
            'name' => 'Not allowed',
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

    public function test_product_owner_can_change_the_slug(): void
    {
        $project = Project::factory()->create(['slug' => 'old-slug']);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->patchJson("/api/projects/{$project->slug}", ['slug' => 'new-slug'])
            ->assertStatus(200)
            ->assertJsonPath('data.slug', 'new-slug');

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'slug' => 'new-slug']);
    }

    public function test_slug_must_be_unique_on_update(): void
    {
        $project = Project::factory()->create(['slug' => 'mine']);
        Project::factory()->create(['slug' => 'taken']);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->patchJson("/api/projects/{$project->slug}", ['slug' => 'taken'])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('slug');
    }

    public function test_updating_a_project_may_keep_its_own_slug(): void
    {
        // The uniqueness rule must ignore the row being updated, so a no-op slug
        // (or any other field change) does not trip a self-collision.
        $project = Project::factory()->create(['slug' => 'keep-me']);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->patchJson("/api/projects/{$project->slug}", ['slug' => 'keep-me', 'name' => 'Renamed'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Renamed');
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

    public function test_archived_projects_stay_listed_and_whoever_archives_reactivates(): void
    {
        // Archiving is a status the product owner (or an admin) sets on the
        // project; reactivating is the same write back to active.
        $project = Project::factory()->create(['status' => 'archived']);
        $owner = $this->member('product-owner', $project);
        $developer = $this->member('developer', $project);

        $this->actingAs($owner)->getJson(route('api.projects.index'))
            ->assertOk()->assertJsonPath('data.0.status', 'archived');
        $this->actingAs($developer)
            ->patchJson(route('api.projects.update', $project->slug), ['status' => 'active'])
            ->assertForbidden();
        $this->actingAs($owner)
            ->patchJson(route('api.projects.update', $project->slug), ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAs($this->admin())
            ->patchJson(route('api.projects.update', $project->slug), ['status' => 'archived'])
            ->assertOk()->assertJsonPath('data.status', 'archived');
    }

    public function test_non_admin_cannot_destroy(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)
            ->deleteJson("/api/projects/{$project->slug}")
            ->assertStatus(403);
    }

    // --- Story 14: goals & priorities ---

    public function test_show_exposes_goals_priorities_and_the_can_block(): void
    {
        $project = Project::factory()->create([
            'goals' => 'Ship the agentic loop.',
            'priorities' => 'Close the MVP.',
        ]);

        $response = $this->actingAs($this->admin())
            ->getJson("/api/projects/{$project->slug}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id', 'slug', 'name', 'description', 'status', 'repo_url',
                    'config', 'goals', 'priorities', 'role', 'can' => ['update'],
                    'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('data.goals', 'Ship the agentic loop.')
            ->assertJsonPath('data.priorities', 'Close the MVP.');
    }

    public function test_show_exposes_the_viewers_own_role(): void
    {
        $project = Project::factory()->create();
        $stakeholder = $this->member('stakeholder', $project);

        $this->actingAs($stakeholder)
            ->getJson("/api/projects/{$project->slug}")
            ->assertJsonPath('data.role', 'stakeholder');

        // An admin who is not a project member reads as 'admin'.
        $this->actingAs($this->admin())
            ->getJson("/api/projects/{$project->slug}")
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_can_update_is_true_for_a_product_owner_and_false_for_a_reader(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $reader = $this->member('developer', $project);

        $this->actingAs($owner)
            ->getJson("/api/projects/{$project->slug}")
            ->assertJsonPath('data.can.update', true);

        $this->actingAs($reader)
            ->getJson("/api/projects/{$project->slug}")
            ->assertJsonPath('data.can.update', false);
    }

    public function test_product_owner_can_write_goals_and_priorities(): void
    {
        $project = Project::factory()->create(['goals' => null, 'priorities' => null]);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}", [
                'goals' => 'Long-term direction.',
                'priorities' => 'What matters now.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.goals', 'Long-term direction.')
            ->assertJsonPath('data.priorities', 'What matters now.');

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'goals' => 'Long-term direction.',
            'priorities' => 'What matters now.',
        ]);
    }

    public function test_goals_and_priorities_are_nullable_on_write(): void
    {
        $project = Project::factory()->create(['goals' => 'x', 'priorities' => 'y']);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}", ['goals' => null, 'priorities' => null])
            ->assertStatus(200)
            ->assertJsonPath('data.goals', null)
            ->assertJsonPath('data.priorities', null);
    }

    public function test_developer_cannot_write_goals(): void
    {
        $project = Project::factory()->create(['goals' => 'untouched']);
        $developer = $this->member('developer', $project);

        $this->actingAs($developer)
            ->patchJson("/api/projects/{$project->slug}", ['goals' => 'hijack'])
            ->assertStatus(403);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'goals' => 'untouched']);
    }

    public function test_stakeholder_cannot_write_priorities(): void
    {
        $project = Project::factory()->create(['priorities' => 'untouched']);
        $stakeholder = $this->member('stakeholder', $project);

        $this->actingAs($stakeholder)
            ->patchJson("/api/projects/{$project->slug}", ['priorities' => 'hijack'])
            ->assertStatus(403);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'priorities' => 'untouched']);
    }

    public function test_agent_token_cannot_write_goals(): void
    {
        // Even a product owner's token is confined to /api/agent/* by
        // authvia:session and cannot reach the human project update route.
        $project = Project::factory()->create(['goals' => 'untouched']);
        $owner = $this->member('product-owner', $project);
        $token = $owner->createToken('agent', ['project:'.$project->slug])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/projects/{$project->slug}", ['goals' => 'hijack'])
            ->assertStatus(403);

        $this->assertDatabaseHas('projects', ['id' => $project->id, 'goals' => 'untouched']);
    }
}
