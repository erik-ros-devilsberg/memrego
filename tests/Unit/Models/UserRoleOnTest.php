<?php

namespace Tests\Unit\Models;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `User::roleOn()` — the single role lookup every policy uses. It reads the
 * user's loaded `projects` relation, so a request's many role checks cost one
 * membership query in total.
 */
class UserRoleOnTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_pivot_role_on_each_project(): void
    {
        $user = User::factory()->create();
        $owned = Project::factory()->create();
        $watched = Project::factory()->create();
        $owned->users()->attach($user->id, ['role' => 'product-owner']);
        $watched->users()->attach($user->id, ['role' => 'stakeholder']);

        $this->assertSame('product-owner', $user->roleOn($owned));
        $this->assertSame('stakeholder', $user->roleOn($watched));
    }

    public function test_returns_null_for_a_non_member(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        Project::factory()->create()->users()->attach($user->id, ['role' => 'developer']);

        $this->assertNull($user->roleOn($project));
    }

    public function test_returns_null_for_an_admin_who_is_not_a_member(): void
    {
        // Admin is a bypass in the policies, not a membership role.
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertNull($admin->roleOn(Project::factory()->create()));
    }

    public function test_repeated_lookups_query_memberships_once(): void
    {
        $user = User::factory()->create();
        $projects = Project::factory()->count(3)->create();
        foreach ($projects as $project) {
            $project->users()->attach($user->id, ['role' => 'developer']);
        }

        DB::enableQueryLog();
        foreach (range(1, 5) as $i) {
            foreach ($projects as $project) {
                $user->roleOn($project);
            }
        }
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(1, $queries);
    }
}
