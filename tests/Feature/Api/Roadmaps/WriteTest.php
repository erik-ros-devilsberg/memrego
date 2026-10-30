<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Store, update and destroy a roadmap: product owners and developers write,
 * stakeholders read, non-members get a 404.
 */
class WriteTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    public function test_unauthenticated_is_refused(): void
    {
        $this->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => 'Plan A'])->assertUnauthorized();
    }

    #[DataProvider('writers')]
    public function test_a_writer_creates_a_roadmap(string $role): void
    {
        $user = $this->member($role);

        $this->actingAs($user)
            ->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => 'Plan A', 'description' => 'Go wide'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Plan A')
            ->assertJsonPath('data.description', 'Go wide')
            ->assertJsonPath('data.chosen', false)
            ->assertJsonPath('data.created_by_name', $user->name)
            ->assertJsonPath('data.milestones', []);

        $this->assertDatabaseHas('roadmaps', ['project_id' => $this->project->id, 'name' => 'Plan A', 'created_by' => $user->id]);
    }

    public function test_a_stakeholder_may_not_create_and_an_outsider_gets_404(): void
    {
        $this->actingAs($this->member('stakeholder'))
            ->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => 'Plan A'])->assertForbidden();
        $this->actingAs($this->outsider())
            ->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => 'Plan A'])->assertNotFound();

        $this->assertDatabaseCount('roadmaps', 0);
    }

    public function test_a_name_is_required_and_chosen_is_not_written_here(): void
    {
        $user = $this->member('product-owner');

        $this->actingAs($user)->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($user)->postJson(route('api.projects.roadmaps.store', $this->at()), ['name' => 'Plan A', 'chosen' => true])
            ->assertCreated()->assertJsonPath('data.chosen', false);
    }

    #[DataProvider('writers')]
    public function test_a_writer_edits_a_roadmap(string $role): void
    {
        $roadmap = $this->roadmap(['name' => 'Plan A', 'description' => 'Old']);

        $this->actingAs($this->member($role))
            ->patchJson(route('api.projects.roadmaps.update', $this->at($roadmap)), ['name' => 'Plan A+', 'description' => null])
            ->assertOk()
            ->assertJsonPath('data.name', 'Plan A+')
            ->assertJsonPath('data.description', null);
    }

    public function test_a_stakeholder_may_not_edit_or_delete(): void
    {
        $roadmap = $this->roadmap(['name' => 'Plan A']);
        $stakeholder = $this->member('stakeholder');

        $this->actingAs($stakeholder)->patchJson(route('api.projects.roadmaps.update', $this->at($roadmap)), ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($stakeholder)->deleteJson(route('api.projects.roadmaps.destroy', $this->at($roadmap)))->assertForbidden();

        $this->assertSame('Plan A', $roadmap->fresh()->name);
    }

    #[DataProvider('writers')]
    public function test_a_writer_deletes_a_roadmap_with_its_milestones(string $role): void
    {
        $roadmap = $this->roadmap();
        $this->milestone($roadmap);

        $this->actingAs($this->member($role))
            ->deleteJson(route('api.projects.roadmaps.destroy', $this->at($roadmap)))
            ->assertNoContent();

        $this->assertDatabaseCount('roadmaps', 0);
        $this->assertDatabaseCount('milestones', 0);
    }

    public function test_a_roadmap_of_another_project_is_404(): void
    {
        $foreign = $this->roadmap([], Project::factory()->create());

        $this->actingAs($this->member('product-owner'))
            ->patchJson(route('api.projects.roadmaps.update', $this->at($foreign)), ['name' => 'Mine'])->assertNotFound();
        $this->assertNotSame('Mine', Roadmap::find($foreign->id)->name);
    }
}
