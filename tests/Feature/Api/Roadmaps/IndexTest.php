<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    public function test_unauthenticated_is_refused(): void
    {
        $this->getJson(route('api.projects.roadmaps.index', $this->at()))->assertUnauthorized();
    }

    public function test_a_non_member_gets_404(): void
    {
        $this->actingAs($this->outsider())->getJson(route('api.projects.roadmaps.index', $this->at()))->assertNotFound();
    }

    public function test_a_stakeholder_reads_the_roadmaps_with_their_milestones_in_order_and_may_not_create(): void
    {
        $roadmap = $this->roadmap(['name' => 'Cloud first']);
        $this->milestone($roadmap, ['position' => 2, 'title' => 'Later']);
        $this->milestone($roadmap, ['position' => 1, 'title' => 'Soon', 'target_date' => '2027-01-15']);
        $this->roadmap([], Project::factory()->create());

        $this->actingAs($this->member('stakeholder'))
            ->getJson(route('api.projects.roadmaps.index', $this->at()))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Cloud first')
            ->assertJsonPath('data.0.chosen', false)
            ->assertJsonPath('data.0.milestones.0.title', 'Soon')
            ->assertJsonPath('data.0.milestones.0.target_date', '2027-01-15')
            ->assertJsonPath('data.0.milestones.1.title', 'Later')
            ->assertJsonPath('data.0.can', ['update' => false, 'delete' => false, 'choose' => false])
            ->assertJsonPath('meta.can_create', false);
    }

    public function test_the_chosen_roadmap_comes_first(): void
    {
        $this->roadmap(['name' => 'Plan A']);
        $this->roadmap(['name' => 'Plan B', 'chosen' => true]);

        $this->actingAs($this->member('developer'))
            ->getJson(route('api.projects.roadmaps.index', $this->at()))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Plan B')
            ->assertJsonPath('data.0.can', ['update' => true, 'delete' => true, 'choose' => false])
            ->assertJsonPath('meta.can_create', true);
    }

    public function test_show_answers_one_roadmap_and_404s_for_another_projects(): void
    {
        $roadmap = $this->roadmap(['name' => 'Plan A']);
        $foreign = $this->roadmap([], Project::factory()->create());
        $viewer = $this->member('stakeholder');

        $this->actingAs($viewer)->getJson(route('api.projects.roadmaps.show', $this->at($roadmap)))
            ->assertOk()->assertJsonPath('data.name', 'Plan A');
        $this->actingAs($viewer)->getJson(route('api.projects.roadmaps.show', $this->at($foreign)))
            ->assertNotFound();
    }
}
