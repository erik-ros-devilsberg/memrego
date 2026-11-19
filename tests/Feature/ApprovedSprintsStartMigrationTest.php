<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `approved` is no longer a sprint status: approving starts the sprint. The data
 * migration moves existing approved sprints to in progress and leaves the rest.
 * We drive up() directly against a seeded legacy row.
 */
class ApprovedSprintsStartMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_sprints_become_in_progress_and_others_stay(): void
    {
        $project = Project::factory()->create();
        $approved = Sprint::factory()->for($project)->create(['slug' => 'approved-one']);
        DB::table('sprints')->where('id', $approved->id)->update(['status' => 'approved']);
        $others = [];
        foreach (SprintStatus::all() as $status) {
            $others[$status->value] = Sprint::factory()->for($project)->create(['slug' => "s-{$status->value}", 'status' => $status]);
        }

        $migration = require database_path('migrations/2026_10_09_120003_start_approved_sprints.php');
        $migration->up();

        $this->assertSame(SprintStatus::IN_PROGRESS, $approved->fresh()->status);
        foreach ($others as $status => $sprint) {
            $this->assertSame($status, $sprint->fresh()->status->value);
        }
    }
}
