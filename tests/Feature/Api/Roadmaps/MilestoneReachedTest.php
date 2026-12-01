<?php

namespace Tests\Feature\Api\Roadmaps;

use App\Events\ProjectChanged;
use App\Models\Milestone;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A milestone is marked reached, and unmarked, by whoever may edit it: product
 * owners and developers, and their agents. Reaching it keeps when.
 */
class MilestoneReachedTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapHelpers;

    #[DataProvider('writers')]
    public function test_a_writer_marks_a_milestone_reached_and_unmarks_it(string $role): void
    {
        $milestone = $this->milestone($this->roadmap());
        $writer = $this->member($role);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($writer)
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => true])
            ->assertOk()
            ->assertJsonPath('data.reached', true)
            ->assertJsonPath('roadmap.milestones.0.reached', true);
        $this->assertNotNull($milestone->fresh()?->reached_at);
        Event::assertDispatched(ProjectChanged::class);

        $this->actingAs($writer)
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => false])
            ->assertOk()
            ->assertJsonPath('data.reached', false)
            ->assertJsonPath('data.reached_at', null);
        $this->assertNull($milestone->fresh()?->reached_at);
    }

    public function test_marking_it_reached_again_keeps_when_it_was_reached(): void
    {
        $milestone = $this->milestone($this->roadmap(), ['reached_at' => '2026-11-01 10:00:00']);

        $this->actingAs($this->member('developer'))
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => true])
            ->assertOk();

        $this->assertSame('2026-11-01 10:00:00', $milestone->fresh()?->reached_at?->format('Y-m-d H:i:s'));
    }

    public function test_reached_must_be_a_boolean(): void
    {
        $milestone = $this->milestone($this->roadmap());

        $this->actingAs($this->member('developer'))
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => 'soon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reached');
    }

    public function test_a_stakeholder_may_not_mark_it_reached(): void
    {
        $milestone = $this->milestone($this->roadmap());

        $this->actingAs($this->member('stakeholder'))
            ->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => true])
            ->assertForbidden();

        $this->assertNull($milestone->fresh()?->reached_at);
    }

    public function test_unauthenticated_is_refused(): void
    {
        $milestone = $this->milestone($this->roadmap());

        $this->patchJson(route('api.projects.milestones.update', $this->at(null, $milestone)), ['reached' => true])->assertUnauthorized();
    }

    public function test_an_agent_marks_a_milestone_reached(): void
    {
        $milestone = $this->milestone($this->roadmap());
        $dev = $this->member('developer');
        $token = AgentToken::mint($dev, 'agent', [$this->project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/agent/v1/projects/{$this->project->slug}/milestones/{$milestone->id}", ['reached' => true])
            ->assertOk()
            ->assertJsonPath('data.reached', true);

        $this->assertInstanceOf(Milestone::class, $milestone->fresh());
        $this->assertNotNull($milestone->fresh()?->reached_at);
    }
}
