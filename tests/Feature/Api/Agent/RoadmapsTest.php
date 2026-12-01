<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Roadmaps and milestones on the agent surface: the agent reads and writes them
 * with its human's rights, as in the dashboard. Choosing a roadmap stays in the
 * dashboard.
 */
class RoadmapsTest extends TestCase
{
    use RefreshDatabase;

    // Lean, as every agent row: no `can` block, no names the agent can look up.
    private const ROADMAP = ['id', 'project_id', 'name', 'description', 'chosen', 'created_by', 'comment_count', 'milestones', 'created_at', 'updated_at'];

    private const MILESTONE = ['id', 'roadmap_id', 'position', 'title', 'description', 'target_date', 'reached', 'reached_at', 'comment_count', 'created_at', 'updated_at'];

    private Project $project;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->base = "/api/agent/v1/projects/{$this->project->slug}";
    }

    private function agentOf(string $role): static
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);
        $token = AgentToken::mint($user, 'agent', [$this->project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function roadmap(): Roadmap
    {
        return Roadmap::factory()->for($this->project)->create();
    }

    private function assertKeys(array $expected, array $row, string $what): void
    {
        $actual = array_keys($row);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual, $what);
    }

    // --- Index / Show --------------------------------------------------------

    public function test_any_member_agent_reads_the_roadmaps_with_their_milestones(): void
    {
        $roadmap = $this->roadmap();
        $first = Milestone::factory()->for($roadmap)->create(['position' => 1]);
        Milestone::factory()->for($roadmap)->create(['position' => 2]);
        $agent = $this->agentOf('stakeholder');

        $row = $agent->getJson("{$this->base}/roadmaps")->assertOk()
            ->assertJsonPath('data.0.id', $roadmap->id)
            ->assertJsonCount(2, 'data.0.milestones')
            ->json('data.0');
        $this->assertKeys(self::ROADMAP, $row, 'index');
        $this->assertKeys(self::MILESTONE, $row['milestones'][0], 'milestone');

        $this->assertKeys(self::ROADMAP, $agent->getJson("{$this->base}/roadmaps/{$roadmap->id}")->assertOk()
            ->assertJsonPath('data.milestones.0.id', $first->id)
            ->json('data'), 'show');
    }

    public function test_a_roadmap_of_another_project_is_404(): void
    {
        $other = Roadmap::factory()->for(Project::factory())->create();

        $this->agentOf('developer')->getJson("{$this->base}/roadmaps/{$other->id}")->assertNotFound();
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson("{$this->base}/roadmaps")->assertUnauthorized();
    }

    // --- Store / Update / Destroy roadmaps -----------------------------------

    public function test_a_developer_agent_creates_edits_and_deletes_a_roadmap(): void
    {
        $agent = $this->agentOf('developer');

        $created = $agent->postJson("{$this->base}/roadmaps", ['name' => 'Plan A', 'description' => 'Fast'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Plan A')
            ->json('data');
        $this->assertKeys(self::ROADMAP, $created, 'store');
        $id = $created['id'];

        $this->assertKeys(self::ROADMAP, $agent->patchJson("{$this->base}/roadmaps/{$id}", ['name' => 'Plan B'])->assertOk()
            ->assertJsonPath('data.name', 'Plan B')
            ->json('data'), 'update');

        $agent->deleteJson("{$this->base}/roadmaps/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('roadmaps', ['id' => $id]);
    }

    public function test_a_stakeholder_agent_cannot_write_a_roadmap(): void
    {
        $roadmap = $this->roadmap();
        $agent = $this->agentOf('stakeholder');

        $agent->postJson("{$this->base}/roadmaps", ['name' => 'Plan A'])->assertForbidden();
        $agent->patchJson("{$this->base}/roadmaps/{$roadmap->id}", ['name' => 'X'])->assertForbidden();
        $agent->deleteJson("{$this->base}/roadmaps/{$roadmap->id}")->assertForbidden();
    }

    public function test_an_agent_cannot_choose_a_roadmap(): void
    {
        $roadmap = $this->roadmap();

        $this->agentOf('product-owner')->putJson("{$this->base}/roadmaps/{$roadmap->id}/chosen")->assertNotFound();
        $this->assertFalse($roadmap->fresh()?->chosen);
    }

    // --- Milestones ----------------------------------------------------------

    public function test_a_developer_agent_adds_edits_orders_and_removes_milestones(): void
    {
        $roadmap = $this->roadmap();
        $agent = $this->agentOf('developer');

        $added = $agent->postJson("{$this->base}/roadmaps/{$roadmap->id}/milestones", ['title' => 'Beta', 'target_date' => '2027-01-15'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Beta')
            ->assertJsonPath('roadmap.id', $roadmap->id)
            ->json();
        $this->assertKeys(self::MILESTONE, $added['data'], 'milestone store');
        $this->assertKeys(self::ROADMAP, $added['roadmap'], 'milestone store roadmap');
        $first = $added['data']['id'];
        $second = $agent->postJson("{$this->base}/roadmaps/{$roadmap->id}/milestones", ['title' => 'Launch'])
            ->assertCreated()->json('data.id');

        $agent->patchJson("{$this->base}/milestones/{$first}", ['title' => 'Public beta'])->assertOk()
            ->assertJsonPath('data.title', 'Public beta');

        $agent->putJson("{$this->base}/roadmaps/{$roadmap->id}/milestones/order", ['ids' => [$second, $first]])->assertOk()
            ->assertJsonPath('roadmap.milestones.0.id', $second);

        $agent->deleteJson("{$this->base}/milestones/{$first}")->assertOk()
            ->assertJsonCount(1, 'roadmap.milestones');
    }

    public function test_a_stakeholder_agent_cannot_write_milestones(): void
    {
        $roadmap = $this->roadmap();
        $milestone = Milestone::factory()->for($roadmap)->create();
        $agent = $this->agentOf('stakeholder');

        $agent->postJson("{$this->base}/roadmaps/{$roadmap->id}/milestones", ['title' => 'X'])->assertForbidden();
        $agent->patchJson("{$this->base}/milestones/{$milestone->id}", ['title' => 'X'])->assertForbidden();
        $agent->putJson("{$this->base}/roadmaps/{$roadmap->id}/milestones/order", ['ids' => [$milestone->id]])->assertForbidden();
        $agent->deleteJson("{$this->base}/milestones/{$milestone->id}")->assertForbidden();
    }

    public function test_a_milestone_of_another_project_is_404(): void
    {
        $other = Milestone::factory()->for(Roadmap::factory()->for(Project::factory()))->create();

        $this->agentOf('developer')->patchJson("{$this->base}/milestones/{$other->id}", ['title' => 'X'])->assertNotFound();
    }
}
