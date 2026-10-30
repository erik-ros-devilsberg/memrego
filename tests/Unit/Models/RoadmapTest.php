<?php

namespace Tests\Unit\Models;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Storage rules for roadmaps: a project's scenarios, each made of milestones in
 * order. Milestones go with their roadmap, roadmaps with their project; a
 * deleted author leaves the roadmap behind.
 */
class RoadmapTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_project_has_roadmaps_made_of_milestones_in_order(): void
    {
        $project = Project::factory()->create();
        $roadmap = Roadmap::factory()->for($project)->create();
        Milestone::factory()->for($roadmap)->create(['position' => 2, 'title' => 'Second']);
        Milestone::factory()->for($roadmap)->create(['position' => 1, 'title' => 'First', 'target_date' => '2027-03-01']);

        $this->assertTrue($project->roadmaps->first()->is($roadmap));
        $this->assertSame(['First', 'Second'], $roadmap->milestones->pluck('title')->all());
        $this->assertSame('2027-03-01', $roadmap->milestones->first()->target_date->format('Y-m-d'));
        $this->assertTrue($roadmap->milestones->first()->roadmap->is($roadmap));
    }

    public function test_a_new_roadmap_is_not_chosen(): void
    {
        $roadmap = Roadmap::factory()->create();

        $this->assertFalse($roadmap->fresh()->chosen);
    }

    public function test_milestones_are_deleted_with_their_roadmap(): void
    {
        $roadmap = Roadmap::factory()->create();
        Milestone::factory()->for($roadmap)->create();

        $roadmap->delete();

        $this->assertDatabaseCount('milestones', 0);
    }

    public function test_roadmaps_are_deleted_with_their_project(): void
    {
        $roadmap = Roadmap::factory()->create();

        $roadmap->project->delete();

        $this->assertDatabaseCount('roadmaps', 0);
    }

    public function test_a_roadmap_survives_its_author_being_deleted(): void
    {
        $author = User::factory()->create();
        $roadmap = Roadmap::factory()->create(['created_by' => $author->id]);

        $author->delete();

        $this->assertNull($roadmap->fresh()->created_by);
    }

    public function test_a_project_reaches_its_milestones_through_its_roadmaps(): void
    {
        $roadmap = Roadmap::factory()->create();
        $milestone = Milestone::factory()->for($roadmap)->create();

        $this->assertTrue($roadmap->project->milestones->first()->is($milestone));
    }
}
