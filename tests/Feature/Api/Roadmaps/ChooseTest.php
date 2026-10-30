<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A product owner marks one roadmap chosen: the one chosen before is unmarked
 * in the same call, so a project has at most one.
 */
class ChooseTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    public function test_choosing_unmarks_the_one_chosen_before_and_answers_both(): void
    {
        $before = $this->roadmap(['chosen' => true]);
        $roadmap = $this->roadmap();
        $elsewhere = $this->roadmap(['chosen' => true], Project::factory()->create());

        $this->actingAs($this->member('product-owner'))
            ->putJson(route('api.projects.roadmaps.choose', $this->at($roadmap)))
            ->assertOk()
            ->assertJsonPath('data.id', $roadmap->id)
            ->assertJsonPath('data.chosen', true)
            ->assertJsonPath('roadmaps.0.id', $before->id)
            ->assertJsonPath('roadmaps.0.chosen', false);

        $this->assertFalse($before->fresh()->chosen);
        $this->assertTrue($roadmap->fresh()->chosen);
        $this->assertTrue($elsewhere->fresh()->chosen);
    }

    public function test_choosing_the_chosen_one_again_changes_nothing_else(): void
    {
        $roadmap = $this->roadmap(['chosen' => true]);

        $this->actingAs($this->member('product-owner'))
            ->putJson(route('api.projects.roadmaps.choose', $this->at($roadmap)))
            ->assertOk()
            ->assertJsonPath('data.chosen', true)
            ->assertJsonPath('roadmaps', []);
    }

    public function test_unchoosing_leaves_the_project_without_a_chosen_roadmap(): void
    {
        $roadmap = $this->roadmap(['chosen' => true]);

        $this->actingAs($this->member('product-owner'))
            ->deleteJson(route('api.projects.roadmaps.unchoose', $this->at($roadmap)))
            ->assertOk()
            ->assertJsonPath('data.chosen', false);

        $this->assertFalse($roadmap->fresh()->chosen);
    }

    public static function others(): array
    {
        return ['developer' => ['developer'], 'stakeholder' => ['stakeholder']];
    }

    #[DataProvider('others')]
    public function test_only_a_product_owner_chooses(string $role): void
    {
        $roadmap = $this->roadmap();
        $user = $this->member($role);

        $this->actingAs($user)->putJson(route('api.projects.roadmaps.choose', $this->at($roadmap)))->assertForbidden();
        $this->actingAs($user)->deleteJson(route('api.projects.roadmaps.unchoose', $this->at($roadmap)))->assertForbidden();

        $this->assertFalse($roadmap->fresh()->chosen);
    }

    public function test_a_product_owner_sees_choose_in_the_row(): void
    {
        $roadmap = $this->roadmap();

        $this->actingAs($this->member('product-owner'))
            ->getJson(route('api.projects.roadmaps.show', $this->at($roadmap)))
            ->assertJsonPath('data.can.choose', true);
    }
}
