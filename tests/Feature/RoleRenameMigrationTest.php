<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The data migration must rewrite existing pivot roles to the agile vocabulary
 * and reverse cleanly. We drive up()/down() directly against seeded legacy rows.
 */
class RoleRenameMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_migration_renames_existing_rows_and_is_reversible(): void
    {
        $project = Project::factory()->create();
        $owner = User::factory()->create();
        $stakeholder = User::factory()->create();

        // Seed rows with the pre-rename values the migration must upgrade.
        DB::table('project_user')->insert([
            ['project_id' => $project->id, 'user_id' => $owner->id, 'role' => 'team', 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $project->id, 'user_id' => $stakeholder->id, 'role' => 'client', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $migration = require database_path('migrations/2026_07_03_120000_rename_project_roles_to_agile_vocabulary.php');

        $migration->up();
        $this->assertSame('product-owner', $this->role($project, $owner));
        $this->assertSame('stakeholder', $this->role($project, $stakeholder));

        $migration->down();
        $this->assertSame('team', $this->role($project, $owner));
        $this->assertSame('client', $this->role($project, $stakeholder));
    }

    private function role(Project $project, User $user): ?string
    {
        return DB::table('project_user')
            ->where('project_id', $project->id)
            ->where('user_id', $user->id)
            ->value('role');
    }
}
