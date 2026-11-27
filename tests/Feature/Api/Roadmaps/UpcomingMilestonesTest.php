<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The Overview's milestone list: the dated milestones still ahead on each
 * visible project's chosen roadmap, earliest first, each naming its project.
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

    public function test_a_member_reads_the_chosen_roadmaps_dated_milestones_ahead_earliest_first(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $other = Project::factory()->create(['name' => 'Other']);
        $user = $this->member('stakeholder');
        $other->users()->attach($user->id, ['role' => 'developer']);

        $chosen = $this->roadmap(['name' => 'Plan A', 'chosen' => true]);
        $this->milestone($chosen, ['title' => 'Launch', 'target_date' => '2027-02-01']);
        $this->milestone($chosen, ['title' => 'Today', 'target_date' => '2026-12-01']);
        $this->milestone($chosen, ['title' => 'Past', 'target_date' => '2026-11-30']);
        $this->milestone($chosen, ['title' => 'Undated', 'target_date' => null]);
        $this->milestone($this->roadmap(['name' => 'Plan B']), ['title' => 'Not chosen', 'target_date' => '2026-12-10']);
        $this->milestone($this->roadmap(['chosen' => true], $other), ['title' => 'Beta', 'target_date' => '2026-12-15']);

        $this->actingAs($user)
            ->getJson(route('api.milestones.upcoming'))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Today', 'Beta', 'Launch'])
            ->assertJsonPath('data.1.target_date', '2026-12-15')
            ->assertJsonPath('data.1.project', ['slug' => $other->slug, 'name' => 'Other'])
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
