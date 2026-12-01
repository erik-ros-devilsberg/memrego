<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The Overview's milestone list: every milestone not yet reached on each
 * visible project's chosen roadmap, past due or undated too: dated earliest
 * first, then undated. A past-due one says so; a reached one is left out.
 */
class UpcomingMilestonesTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unauthenticated_is_refused(): void
    {
        $this->getJson(route('api.milestones.upcoming'))->assertUnauthorized();
    }

    public function test_a_member_reads_the_chosen_roadmaps_milestones_not_yet_reached(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $other = Project::factory()->create(['name' => 'Other']);
        $user = $this->member('stakeholder');
        $other->users()->attach($user->id, ['role' => 'developer']);

        $chosen = $this->roadmap(['name' => 'Plan A', 'chosen' => true]);
        $this->milestone($chosen, ['title' => 'Launch', 'target_date' => '2027-02-01', 'position' => 1]);
        $this->milestone($chosen, ['title' => 'Today', 'target_date' => '2026-12-01', 'position' => 2]);
        $this->milestone($chosen, ['title' => 'Past', 'target_date' => '2026-11-30', 'position' => 3]);
        $this->milestone($chosen, ['title' => 'Undated', 'target_date' => null, 'position' => 4]);
        $this->milestone($chosen, ['title' => 'Reached', 'target_date' => '2026-12-05', 'reached_at' => '2026-11-29 12:00:00', 'position' => 5]);
        $this->milestone($this->roadmap(['name' => 'Plan B']), ['title' => 'Not chosen', 'target_date' => '2026-12-10']);
        $this->milestone($this->roadmap(['chosen' => true], $other), ['title' => 'Beta', 'target_date' => '2026-12-15']);

        $this->actingAs($user)
            ->getJson(route('api.milestones.upcoming'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Past', 'Today', 'Beta', 'Launch', 'Undated'])
            ->assertJsonPath('data.*.overdue', [true, false, false, false, false])
            ->assertJsonPath('data.2.target_date', '2026-12-15')
            ->assertJsonPath('data.2.project', ['slug' => $other->slug, 'name' => 'Other'])
            ->assertJsonPath('data.0.roadmap', ['id' => $chosen->id, 'name' => 'Plan A']);
    }

    public function test_milestones_of_projects_the_viewer_is_not_on_or_that_are_archived_are_left_out(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $user = $this->member('developer');
        $archived = Project::factory()->create(['status' => 'archived']);
        $archived->users()->attach($user->id, ['role' => 'developer']);
        $this->milestone($this->roadmap(['chosen' => true], Project::factory()->create()), ['target_date' => '2026-12-05']);
        $this->milestone($this->roadmap(['chosen' => true], $archived), ['target_date' => '2026-12-05']);

        $this->actingAs($user)->getJson(route('api.milestones.upcoming'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_admin_reads_every_active_projects_milestones(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->milestone($this->roadmap(['chosen' => true]), ['title' => 'Mine to see', 'target_date' => '2026-12-05']);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->getJson(route('api.milestones.upcoming'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Mine to see']);
    }
}
