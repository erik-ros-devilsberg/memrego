<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DropStaleKindMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_10_11_120000_drop_stale_kind_from_projects_table.php');
    }

    public function test_it_drops_a_stale_required_kind_column_so_projects_can_be_created(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->string('kind'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('projects', 'kind'));
        $this->assertModelExists(Project::factory()->create());
    }

    public function test_it_leaves_a_database_without_the_column_alone(): void
    {
        $this->assertFalse(Schema::hasColumn('projects', 'kind'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('projects', 'kind'));
    }
}
