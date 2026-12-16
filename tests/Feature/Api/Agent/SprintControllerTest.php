<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Support\AgentToken;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent sprints surface: full CRUD gated by token abilities, reusing the
 * human story-sync + status cascade. Approval and closing stay human-only —
 * there is no approve or close route, a write cannot start a sprint (only
 * approval does) nor set `done`; `review` is how an agent says it is finished.
 */
class SprintControllerTest extends TestCase
{
    use RefreshDatabase;

    // Tokens carry only a project scope now; the $action arg is retained for
    // call-site brevity but no longer shapes the token. What the agent may do is
    // decided by the owner's role (default product-owner).
    private function agentToken(Project $project, string $action = 'read', string $role = 'product-owner', bool $humanSendsToReview = true): string
    {
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => $role]);

        $new = AgentToken::mint($agent, 'agent', [$project]);
        TokenScope::setHumanSendsToReview($new->accessToken, $project, $humanSendsToReview);

        return $new->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_index_returns_project_sprints(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->count(2)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.can');
    }

    public function test_token_scoped_to_another_project_returns_403(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $token = $this->agentToken($a, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$b->slug}/sprints")
            ->assertStatus(403);
    }

    public function test_show_returns_sprint_with_stories(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $sprint->slug)
            ->assertJsonPath('data.stories', []);
    }

    public function test_show_carries_its_work_packages_as_references(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $assignee = User::factory()->create();
        $first = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 1, 'title' => 'First', 'description' => 'A long body.', 'checklist' => [['text' => 'step', 'done' => false]]]);
        $second = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 2, 'title' => 'Second', 'user_story_id' => $story->id, 'assignee_id' => $assignee->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertOk()
            ->assertJsonPath('data.work_packages', [
                ['id' => $first->id, 'title' => 'First', 'status' => WorkPackageStatus::OPEN->value, 'assignee_id' => null, 'story' => null, 'repository' => null],
                ['id' => $second->id, 'title' => 'Second', 'status' => WorkPackageStatus::IN_PROGRESS->value, 'assignee_id' => $assignee->id, 'story' => $story->slug, 'repository' => null],
            ])
            ->assertJsonMissingPath('data.work_packages.0.description')
            ->assertJsonMissingPath('data.work_packages.0.checklist');
    }

    public function test_show_carries_an_empty_list_when_the_sprint_has_no_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertOk()
            ->assertJsonPath('data.work_packages', []);
    }

    public function test_index_embeds_no_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        WorkPackage::factory()->create(['sprint_id' => $sprint->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/sprints")
            ->assertOk()
            ->assertJsonMissingPath('data.0.work_packages');
    }

    public function test_legacy_tasks_json_is_ignored_on_create_and_update(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        // Work packages are their own resource; the old tasks checklist field is dropped.
        $this->asAgent($token)
            ->postJson("/api/agent/v1/projects/{$project->slug}/sprints", [
                'slug' => 'legacy', 'name' => 'Legacy', 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
                'tasks' => [['text' => 'build', 'done' => false]],
            ])
            ->assertStatus(201)
            ->assertJsonMissingPath('data.tasks');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/legacy", [
                'tasks' => [['text' => 'build', 'done' => true]],
            ])
            ->assertOk()
            ->assertJsonMissingPath('data.tasks');

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_store_creates_sprint_and_links_stories(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::READY]);
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'product-owner']);
        $token = AgentToken::mint($agent, 'agent', [$project])->plainTextToken;

        $this->asAgent($token)
            ->postJson("/api/agent/v1/projects/{$project->slug}/sprints", [
                'slug' => 'shaped-by-agent', 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
                'name' => 'Shaped by agent',
                'goal' => 'ship it',
                'stories' => [$story->slug],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'shaped-by-agent')
            ->assertJsonPath('data.status', SprintStatus::PROPOSED)
            ->assertJsonPath('data.start_date', '2026-09-28')
            ->assertJsonPath('data.end_date', '2026-10-02')
            ->assertJsonCount(1, 'data.stories');

        $this->assertDatabaseHas('sprints', [
            'project_id' => $project->id,
            'slug' => 'shaped-by-agent',
            'shaped_by' => $agent->id,
        ]);
    }

    public function test_cancelling_a_sprint_that_still_has_stories_is_refused(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $sprint->stories()->save($story);
        $token = $this->agentToken($project, 'write');

        // The agent sends each story back to the backlog or archives it first.
        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::CANCELLED,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'sprint_id' => $sprint->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
    }

    public function test_a_story_the_agent_adds_to_a_running_sprint_is_in_the_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story = UserStory::factory()->create([
            'project_id' => $project->id, 'slug' => 'joins', 'status' => UserStoryStatus::READY,
        ]);

        $this->asAgent($this->agentToken($project, 'write'))
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", ['stories' => ['joins']])
            ->assertStatus(200);

        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
    }

    public function test_agent_moves_a_finished_sprint_to_review_without_touching_its_stories(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id,
            'status' => SprintStatus::IN_PROGRESS,
        ]);
        $sprint->stories()->save($story);
        $token = $this->agentToken($project, 'write', 'developer', humanSendsToReview: false);

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::REVIEW,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::REVIEW);

        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
    }

    public function test_while_a_human_sends_to_review_the_agent_cannot_move_a_sprint_into_or_out_of_review(): void
    {
        $project = Project::factory()->create();
        $running = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $inReview = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $token = $this->agentToken($project, 'write', 'developer');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$running->slug}", ['status' => SprintStatus::REVIEW])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status')
            ->assertJsonPath('errors.status.0', 'A human developer sends this sprint to review: report your work as done and stop. (This agent token has "human sends to review" on for this project.)');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$inReview->slug}", ['status' => SprintStatus::IN_PROGRESS])
            ->assertStatus(422);

        $this->assertSame(SprintStatus::IN_PROGRESS, $running->fresh()->status);
        $this->assertSame(SprintStatus::REVIEW, $inReview->fresh()->status);
    }

    public function test_while_a_human_sends_to_review_the_agent_still_edits_the_sprint_otherwise(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);

        $this->asAgent($this->agentToken($project, 'write'))
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", ['risks' => 'Tight', 'status' => SprintStatus::IN_PROGRESS])
            ->assertOk();
    }

    public function test_agent_cannot_change_the_goal_or_dates_of_a_started_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS, 'goal' => 'Ship it.',
            'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
        ]);
        $token = $this->agentToken($project, 'write', humanSendsToReview: false);
        $url = "/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}";

        $this->asAgent($token)->patchJson($url, ['goal' => 'Changed', 'end_date' => '2026-10-09'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['goal', 'end_date']);

        $this->asAgent($token)->patchJson($url, ['status' => SprintStatus::REVIEW])->assertOk();
    }

    public function test_agent_cannot_close_via_update(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id,
            'status' => SprintStatus::REVIEW,
        ]);
        $sprint->stories()->save($story);
        $token = $this->agentToken($project, 'write');

        // Even a product owner's agent cannot mark a sprint done.
        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::DONE,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id, 'status' => SprintStatus::REVIEW]);
        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::IN_SPRINT,
        ]);
    }

    public function test_destroy_deletes_the_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->deleteJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('sprints', ['id' => $sprint->id]);
    }

    // --- approval stays human-only -------------------------------------------

    public function test_agent_cannot_approve_via_update(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id,
            'status' => SprintStatus::PROPOSED,
        ]);
        $sprint->stories()->save($story);
        $token = $this->agentToken($project, 'write');

        // Even with full write ability, a token cannot start the sprint (the
        // only way in is approval) nor send the old `approved` status, so the
        // approval cascade cannot fire from a token.
        foreach (['approved', SprintStatus::IN_PROGRESS->value, SprintStatus::REVIEW->value] as $status) {
            $this->asAgent($token)
                ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", [
                    'status' => $status,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('status');
        }

        $this->assertDatabaseHas('sprints', [
            'id' => $sprint->id,
            'status' => SprintStatus::PROPOSED,
        ]);
        // The story was not swept into the sprint by a side-effect approval.
        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
    }

    public function test_store_cannot_create_a_started_sprint(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        foreach (['approved', SprintStatus::IN_PROGRESS->value, SprintStatus::REVIEW->value] as $status) {
            $this->asAgent($token)
                ->postJson("/api/agent/v1/projects/{$project->slug}/sprints", [
                    'slug' => "sneaky-{$status}",
                    'name' => 'Sneaky start',
                    'start_date' => '2026-11-09',
                    'end_date' => '2026-11-13',
                    'status' => $status,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('status');
        }
    }

    public function test_no_approve_route_exists_on_the_agent_surface(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(404);
    }

    public function test_no_close_route_exists_on_the_agent_surface(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}/close")
            ->assertStatus(404);
    }
}
