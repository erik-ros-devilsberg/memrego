<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMemberControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function user(): User
    {
        return User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = $this->user();
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    // --- Index / visibility ---

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/members")->assertStatus(401);
    }

    public function test_non_member_index_returns_404(): void
    {
        $project = Project::factory()->create();
        $outsider = $this->member('product-owner', Project::factory()->create());

        $this->actingAs($outsider)
            ->getJson("/api/projects/{$project->slug}/members")
            ->assertStatus(404);
    }

    public function test_member_sees_the_roster_with_can_hints_and_meta(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $this->member('developer', $project);

        $response = $this->actingAs($owner)
            ->getJson("/api/projects/{$project->slug}/members");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'email', 'role', 'can' => ['update', 'remove']]],
                'meta' => ['can_manage', 'assignable_roles'],
            ])
            ->assertJsonPath('meta.can_manage', true)
            ->assertJsonPath('meta.assignable_roles', ['developer', 'stakeholder']);

        $this->assertCount(2, $response->json('data'));
    }

    public function test_developer_sees_the_roster_read_only(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $this->member('product-owner', $project);

        $response = $this->actingAs($developer)
            ->getJson("/api/projects/{$project->slug}/members");

        $response->assertOk()
            ->assertJsonPath('meta.can_manage', false)
            ->assertJsonPath('meta.assignable_roles', []);

        // Every row is read-only for a developer.
        foreach ($response->json('data') as $row) {
            $this->assertFalse($row['can']['update']);
            $this->assertFalse($row['can']['remove']);
        }
    }

    public function test_admin_index_can_manage_and_offers_every_role(): void
    {
        $project = Project::factory()->create();
        $this->member('developer', $project);

        $this->actingAs($this->admin())
            ->getJson("/api/projects/{$project->slug}/members")
            ->assertOk()
            ->assertJsonPath('meta.can_manage', true)
            ->assertJsonPath('meta.assignable_roles', ['product-owner', 'developer', 'stakeholder']);
    }

    // --- Store (add / invite member) ---

    public function test_admin_can_add_an_existing_user_in_any_role(): void
    {
        $project = Project::factory()->create();
        $newcomer = $this->user();

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => $newcomer->email,
                'role' => 'product-owner',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'product-owner')
            ->assertJsonPath('data.id', $newcomer->id);

        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $newcomer->id,
            'role' => 'product-owner',
        ]);
    }

    public function test_owner_can_invite_a_person_not_yet_in_the_system(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $response = $this->actingAs($owner)
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'newcomer@example.com',
                'name' => 'New Comer',
                'role' => 'developer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'newcomer@example.com')
            ->assertJsonPath('data.name', 'New Comer')
            ->assertJsonPath('data.role', 'developer');

        // The person now exists as a passwordless account attached to the project.
        $this->assertDatabaseHas('users', ['email' => 'newcomer@example.com', 'name' => 'New Comer']);
        $invited = User::where('email', 'newcomer@example.com')->first();
        $this->assertNull($invited->password);
        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $invited->id,
            'role' => 'developer',
        ]);
    }

    public function test_invite_without_a_name_defaults_it_from_the_email(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'jane.doe@example.com',
                'role' => 'stakeholder',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'jane.doe');
    }

    public function test_product_owner_can_invite_a_developer(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'dev@example.com',
                'role' => 'developer',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'developer');
    }

    public function test_product_owner_cannot_grant_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'someone@example.com',
                'role' => 'product-owner',
            ])
            ->assertForbidden();

        // The invite is refused whole — no orphan user is created.
        $this->assertDatabaseMissing('users', ['email' => 'someone@example.com']);
    }

    public function test_developer_cannot_add_members(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);

        $this->actingAs($developer)
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'nope@example.com',
                'role' => 'stakeholder',
            ])
            ->assertForbidden();
    }

    public function test_store_rejects_an_invalid_role(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'someone@example.com',
                'role' => 'client',
            ])
            ->assertStatus(422);
    }

    public function test_store_rejects_a_malformed_email(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => 'not-an-email',
                'role' => 'developer',
            ])
            ->assertStatus(422);
    }

    public function test_store_rejects_someone_already_a_member(): void
    {
        $project = Project::factory()->create();
        $existing = $this->member('developer', $project);

        $this->actingAs($this->admin())
            ->postJson("/api/projects/{$project->slug}/members", [
                'email' => $existing->email,
                'role' => 'stakeholder',
            ])
            ->assertStatus(422);
    }

    // --- Update (change role) ---

    public function test_admin_can_change_any_role_including_to_product_owner(): void
    {
        $project = Project::factory()->create();
        $this->member('product-owner', $project); // keep an owner so we're not demoting the last
        $target = $this->member('developer', $project);

        $this->actingAs($this->admin())
            ->patchJson("/api/projects/{$project->slug}/members/{$target->id}", ['role' => 'product-owner'])
            ->assertOk()
            ->assertJsonPath('data.role', 'product-owner');

        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $target->id,
            'role' => 'product-owner',
        ]);
    }

    public function test_product_owner_can_change_a_developer_to_stakeholder(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $target = $this->member('developer', $project);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}/members/{$target->id}", ['role' => 'stakeholder'])
            ->assertOk()
            ->assertJsonPath('data.role', 'stakeholder');
    }

    public function test_product_owner_cannot_promote_a_member_to_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $target = $this->member('developer', $project);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}/members/{$target->id}", ['role' => 'product-owner'])
            ->assertForbidden();
    }

    public function test_product_owner_cannot_change_another_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $other = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->patchJson("/api/projects/{$project->slug}/members/{$other->id}", ['role' => 'developer'])
            ->assertForbidden();
    }

    public function test_developer_cannot_change_roles(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $target = $this->member('stakeholder', $project);

        $this->actingAs($developer)
            ->patchJson("/api/projects/{$project->slug}/members/{$target->id}", ['role' => 'developer'])
            ->assertForbidden();
    }

    // --- Destroy (remove member) ---

    public function test_admin_can_remove_a_member(): void
    {
        $project = Project::factory()->create();
        $this->member('product-owner', $project);
        $target = $this->member('developer', $project);

        $this->actingAs($this->admin())
            ->deleteJson("/api/projects/{$project->slug}/members/{$target->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('project_user', [
            'project_id' => $project->id,
            'user_id' => $target->id,
        ]);
    }

    public function test_product_owner_can_remove_a_developer(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $target = $this->member('developer', $project);

        $this->actingAs($owner)
            ->deleteJson("/api/projects/{$project->slug}/members/{$target->id}")
            ->assertNoContent();
    }

    public function test_product_owner_cannot_remove_another_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $other = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->deleteJson("/api/projects/{$project->slug}/members/{$other->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $other->id,
        ]);
    }

    public function test_a_non_member_target_is_404(): void
    {
        $project = Project::factory()->create();
        $this->member('product-owner', $project);
        $stranger = $this->user();

        $this->actingAs($this->admin())
            ->deleteJson("/api/projects/{$project->slug}/members/{$stranger->id}")
            ->assertStatus(404);
    }

    // --- Last-owner guard ---

    public function test_the_last_product_owner_cannot_be_removed(): void
    {
        $project = Project::factory()->create();
        $sole = $this->member('product-owner', $project);
        $this->member('developer', $project);

        $this->actingAs($this->admin())
            ->deleteJson("/api/projects/{$project->slug}/members/{$sole->id}")
            ->assertStatus(422);

        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $sole->id,
            'role' => 'product-owner',
        ]);
    }

    public function test_the_last_product_owner_cannot_be_demoted(): void
    {
        $project = Project::factory()->create();
        $sole = $this->member('product-owner', $project);

        $this->actingAs($this->admin())
            ->patchJson("/api/projects/{$project->slug}/members/{$sole->id}", ['role' => 'developer'])
            ->assertStatus(422);

        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $sole->id,
            'role' => 'product-owner',
        ]);
    }

    public function test_a_product_owner_can_be_removed_when_another_remains(): void
    {
        $project = Project::factory()->create();
        $one = $this->member('product-owner', $project);
        $this->member('product-owner', $project);

        $this->actingAs($this->admin())
            ->deleteJson("/api/projects/{$project->slug}/members/{$one->id}")
            ->assertNoContent();
    }
}
