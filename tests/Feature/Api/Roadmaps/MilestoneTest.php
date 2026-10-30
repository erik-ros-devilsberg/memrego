<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Milestones: added at the end of their roadmap, edited, reordered and removed
 * by whoever may update the roadmap. Every write answers the roadmap row.
 */
class MilestoneTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    public function test_unauthenticated_is_refused(): void
    {
        $roadmap = $this->roadmap();

        $this->postJson(route('api.projects.roadmaps.milestones.store', $this->at($roadmap)), ['title' => 'Beta'])->assertUnauthorized();
    }

    #[DataProvider('writers')]
    public function test_a_writer_adds_a_milestone_at_the_end(string $role): void
    {
        $roadmap = $this->roadmap();
        $this->milestone($roadmap, ['position' => 4, 'title' => 'Alpha']);

        $this->actingAs($this->member($role))
            ->postJson(route('api.projects.roadmaps.milestones.store', $this->at($roadmap)), [
                'title' => 'Beta', 'description' => 'Invite ten teams', 'target_date' => '2027-02-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Beta')
            ->assertJsonPath('data.position', 5)
            ->assertJsonPath('data.target_date', '2027-02-01')
            ->assertJsonPath('roadmap.id', $roadmap->id)
            ->assertJsonPath('roadmap.milestones.1.title', 'Beta');
    }

    public function test_a_milestone_needs_a_title_and_a_real_date(): void
    {
        $roadmap = $this->roadmap();

        $this->actingAs($this->member('developer'))
            ->postJson(route('api.projects.roadmaps.milestones.store', $this->at($roadmap)), ['title' => '', 'target_date' => '2027-02-31'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'target_date']);
    }

    #[DataProvider('writers')]
    public function test_a_writer_edits_a_milestone(string $role): void
    {
        $roadmap = $this->roadmap();
        $milestone = $this->milestone($roadmap, ['title' => 'Beta', 'target_date' => '2027-02-01']);

        $this->actingAs($this->member($role))
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['title' => 'Public beta', 'target_date' => null])
            ->assertOk()
            ->assertJsonPath('data.title', 'Public beta')
            ->assertJsonPath('data.target_date', null)
            ->assertJsonPath('roadmap.milestones.0.title', 'Public beta');
    }

    #[DataProvider('writers')]
    public function test_a_writer_removes_a_milestone(string $role): void
    {
        $roadmap = $this->roadmap();
        $milestone = $this->milestone($roadmap);

        $this->actingAs($this->member($role))
            ->deleteJson(route('api.projects.milestones.destroy', $this->at(null, $milestone)))
            ->assertOk()
            ->assertJsonPath('roadmap.milestones', []);

        $this->assertDatabaseCount('milestones', 0);
    }

    public function test_a_stakeholder_may_not_write_milestones(): void
    {
        $roadmap = $this->roadmap();
        $milestone = $this->milestone($roadmap, ['title' => 'Beta']);
        $stakeholder = $this->member('stakeholder');

        $this->actingAs($stakeholder)->postJson(route('api.projects.roadmaps.milestones.store', $this->at($roadmap)), ['title' => 'Mine'])->assertForbidden();
        $this->actingAs($stakeholder)->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['title' => 'Mine'])->assertForbidden();
        $this->actingAs($stakeholder)->deleteJson(route('api.projects.milestones.destroy', $this->at(null, $milestone)))->assertForbidden();
        $this->actingAs($stakeholder)->putJson(route('api.projects.roadmaps.milestones.order', $this->at($roadmap)), ['ids' => [$milestone->id]])->assertForbidden();

        $this->assertSame('Beta', $milestone->fresh()->title);
    }

    public function test_a_milestone_of_another_project_is_404(): void
    {
        $foreign = $this->milestone($this->roadmap([], Project::factory()->create()));

        $this->actingAs($this->member('product-owner'))
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $foreign)), ['title' => 'Mine'])
            ->assertNotFound();
    }

    public function test_reordering_takes_every_milestone_of_the_roadmap_in_the_new_order(): void
    {
        $roadmap = $this->roadmap();
        $a = $this->milestone($roadmap, ['position' => 1, 'title' => 'A']);
        $b = $this->milestone($roadmap, ['position' => 2, 'title' => 'B']);
        $c = $this->milestone($roadmap, ['position' => 3, 'title' => 'C']);

        $this->actingAs($this->member('developer'))
            ->putJson(route('api.projects.roadmaps.milestones.order', $this->at($roadmap)), ['ids' => [$c->id, $a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('roadmap.milestones.0.title', 'C')
            ->assertJsonPath('roadmap.milestones.1.title', 'A')
            ->assertJsonPath('roadmap.milestones.2.title', 'B');
    }

    public function test_reordering_with_a_missing_or_foreign_milestone_is_a_422(): void
    {
        $roadmap = $this->roadmap();
        $a = $this->milestone($roadmap, ['position' => 1]);
        $b = $this->milestone($roadmap, ['position' => 2]);
        $foreign = $this->milestone($this->roadmap());
        $owner = $this->member('product-owner');

        $this->actingAs($owner)->putJson(route('api.projects.roadmaps.milestones.order', $this->at($roadmap)), ['ids' => [$b->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->actingAs($owner)->putJson(route('api.projects.roadmaps.milestones.order', $this->at($roadmap)), ['ids' => [$b->id, $a->id, $foreign->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->actingAs($owner)->putJson(route('api.projects.roadmaps.milestones.order', $this->at($roadmap)), ['ids' => [$a->id, $a->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
    }
}
