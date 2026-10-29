<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin's list of every account: who they are and how many projects they
 * are on, never a secret, with `can.delete` so the users page offers Delete.
 */
class UserIndexTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }

    public function test_an_admin_lists_every_user_by_name(): void
    {
        $admin = $this->user(['name' => 'Ada', 'is_admin' => true]);
        $bob = $this->user(['name' => 'Bob', 'email' => 'bob@example.com']);
        Project::factory()->create()->users()->attach($bob->id, ['role' => 'developer']);

        $this->actingAs($admin)->getJson(route('api.users.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Ada')
            ->assertJsonPath('data.0.is_admin', true)
            ->assertJsonPath('data.1.name', 'Bob')
            ->assertJsonPath('data.1.email', 'bob@example.com')
            ->assertJsonPath('data.1.projects_count', 1)
            ->assertJsonPath('data.1.can.delete', true)
            ->assertJsonMissingPath('data.1.password')
            ->assertJsonMissingPath('data.1.two_factor_secret');
    }

    public function test_the_last_admin_is_offered_no_delete(): void
    {
        $admin = $this->user(['name' => 'Ada', 'is_admin' => true]);

        $this->actingAs($admin)->getJson(route('api.users.index'))
            ->assertOk()
            ->assertJsonPath('data.0.can.delete', false);

        $this->user(['name' => 'Bea', 'is_admin' => true]);
        $this->actingAs($admin)->getJson(route('api.users.index'))
            ->assertJsonPath('data.0.can.delete', true)
            ->assertJsonPath('data.1.can.delete', true);
    }

    public function test_a_non_admin_is_forbidden(): void
    {
        $project = Project::factory()->create();
        $owner = $this->user();
        $project->users()->attach($owner->id, ['role' => 'product-owner']);

        $this->actingAs($owner)->getJson(route('api.users.index'))->assertForbidden();
    }

    public function test_unauthenticated_gets_401(): void
    {
        $this->getJson(route('api.users.index'))->assertUnauthorized();
    }
}
