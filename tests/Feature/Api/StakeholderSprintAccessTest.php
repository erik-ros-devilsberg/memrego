<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Stakeholders follow the outcome of their requests, not how the team runs the
// work: the API gives them no sprint, and no work package, anywhere.
class StakeholderSprintAccessTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Sprint $sprint;

    private UserStory $story;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => 'in_progress']);
        $this->story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => 'in_sprint']);
        $this->sprint->stories()->attach($this->story->id);
        WorkPackage::factory()->create(['sprint_id' => $this->sprint->id, 'user_story_id' => $this->story->id]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function sprintReads(): array
    {
        $p = $this->project->slug;
        $s = $this->sprint->slug;

        return ["/api/projects/{$p}/sprints", "/api/projects/{$p}/sprints/{$s}", "/api/projects/{$p}/sprints/{$s}/work-packages"];
    }

    public function test_a_stakeholder_reads_no_sprint_and_no_work_package(): void
    {
        $stakeholder = $this->member('stakeholder');

        foreach ($this->sprintReads() as $url) {
            $this->actingAs($stakeholder)->getJson($url)->assertForbidden();
        }
    }

    public function test_developers_and_product_owners_still_read_them(): void
    {
        foreach (['developer', 'product-owner'] as $role) {
            $user = $this->member($role);
            foreach ($this->sprintReads() as $url) {
                $this->actingAs($user)->getJson($url)->assertOk();
            }
        }
    }

    public function test_a_stakeholders_agent_token_reads_no_sprint_either(): void
    {
        $token = $this->member('stakeholder')->createToken('agent', ["project:{$this->project->slug}"])->plainTextToken;
        $p = $this->project->slug;

        foreach (["/api/agent/projects/{$p}/sprints", "/api/agent/projects/{$p}/sprints/{$this->sprint->slug}", "/api/agent/projects/{$p}/sprints/{$this->sprint->slug}/work-packages", "/api/agent/projects/{$p}/work-packages"] as $url) {
            $this->withToken($token)->getJson($url)->assertForbidden();
        }
    }

    public function test_the_project_summary_carries_no_sprint_for_a_stakeholder(): void
    {
        $summary = fn (User $u) => $this->actingAs($u)->getJson("/api/projects/{$this->project->slug}/summary")->assertOk();

        $stakeholder = $summary($this->member('stakeholder'));
        $stakeholder->assertJsonPath('data.running_sprint', null);
        $stakeholder->assertJsonMissingPath('data.sprints');

        $summary($this->member('developer'))->assertJsonPath('data.running_sprint.slug', $this->sprint->slug);
    }

    public function test_a_story_carries_no_sprint_for_a_stakeholder(): void
    {
        $show = fn (User $u) => $this->actingAs($u)->getJson(route('projects.stories.show', [$this->project, $this->story]))->assertOk();

        $show($this->member('stakeholder'))->assertJsonPath('data.sprint', null);
        $show($this->member('developer'))->assertJsonPath('data.sprint.slug', $this->sprint->slug);
    }

    public function test_the_project_says_what_the_viewer_may_see(): void
    {
        $can = fn (User $u) => $this->actingAs($u)->getJson("/api/projects/{$this->project->slug}")->assertOk()->json('data.can');

        $this->assertSame(['view_sprints' => false, 'view_roadmaps' => false], array_intersect_key($can($this->member('stakeholder')), ['view_sprints' => 1, 'view_roadmaps' => 1]));
        $this->assertSame(['view_sprints' => true, 'view_roadmaps' => true], array_intersect_key($can($this->member('developer')), ['view_sprints' => 1, 'view_roadmaps' => 1]));
    }
}
