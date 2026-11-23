<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent user-stories surface: full CRUD gated purely by token abilities,
 * blanket project-wide reads, lean payloads (no dashboard `can` blocks).
 */
class UserStoryControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A token whose owner holds the given role on the project (product-owner by
     * default). Tokens carry only a project scope now, so the read/write $action
     * arg no longer shapes the token (kept for call-site brevity); what the agent
     * may do is decided by the owner's role. Role rules live in
     * OwnerAuthorizationTest, cross-project scope in ProjectScopeTest.
     */
    private function agentToken(Project $project, string $action = 'read', string $role = 'product-owner'): string
    {
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => $role]);

        return $agent->createToken('agent', ["project:{$project->id}"])->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_index_returns_whole_backlog_regardless_of_owner(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->count(3)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_index_payload_is_lean(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertStatus(200)
            ->assertJsonMissingPath('data.0.can')
            ->assertJsonMissingPath('meta.can_create');
    }

    public function test_token_scoped_to_another_project_returns_403(): void
    {
        $a = Project::factory()->create();
        $b = Project::factory()->create();
        $token = $this->agentToken($a, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$b->slug}/stories")
            ->assertStatus(403);
    }

    public function test_show_returns_a_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200)
            ->assertJsonPath('data.slug', $story->slug);
    }

    public function test_show_carries_its_sprint_and_its_requests_as_references(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $closed = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::DONE]);
        $running = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story->sprints()->attach([$closed->id, $running->id]);
        $bug = Submission::factory()->bug()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'title' => 'It breaks', 'status' => SubmissionStatus::PROMOTED]);
        $feature = Submission::factory()->feature()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'title' => 'Add it', 'status' => SubmissionStatus::PROMOTED]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertOk()
            ->assertJsonPath('data.sprint', ['slug' => $running->slug, 'status' => SprintStatus::IN_PROGRESS->value])
            ->assertJsonPath('data.submissions', [
                ['id' => $bug->id, 'type' => SubmissionType::BUG, 'title' => 'It breaks', 'status' => SubmissionStatus::PROMOTED],
                ['id' => $feature->id, 'type' => SubmissionType::FEATURE, 'title' => 'Add it', 'status' => SubmissionStatus::PROMOTED],
            ])
            ->assertJsonMissingPath('data.submissions.0.body');
    }

    public function test_show_carries_a_null_sprint_and_no_requests_for_a_backlog_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertOk()
            ->assertJsonPath('data.sprint', null)
            ->assertJsonPath('data.submissions', []);
    }

    public function test_show_carries_no_sprint_for_a_stakeholder(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story->sprints()->attach($sprint->id);
        $token = $this->agentToken($project, 'read', 'stakeholder');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertOk()
            ->assertJsonPath('data.sprint', null);
    }

    public function test_index_embeds_no_sprint_and_no_requests(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")
            ->assertOk()
            ->assertJsonMissingPath('data.0.sprint')
            ->assertJsonMissingPath('data.0.submissions');
    }

    public function test_store_creates_a_story(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->postJson("/api/agent/v1/projects/{$project->slug}/stories", [
                'slug' => 'shaped-by-agent',
                'title' => 'Shaped by agent',
                'description' => 'body',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'shaped-by-agent')
            ->assertJsonMissingPath('data.can');

        $this->assertDatabaseHas('user_stories', [
            'project_id' => $project->id,
            'slug' => 'shaped-by-agent',
        ]);
    }

    public function test_an_agent_cannot_set_a_story_done(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $token = $this->agentToken($project, 'write');
        $url = "/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}";

        $this->asAgent($token)->patchJson($url, ['status' => UserStoryStatus::DONE])
            ->assertStatus(422)->assertJsonValidationErrors('status');

        // Acceptance is human-only: there is no agent route for it.
        $this->asAgent($token)->patchJson("{$url}/accept")->assertNotFound();

        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
    }

    public function test_update_changes_fields(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'title' => 'Old']);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}", [
                'title' => 'New title',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'New title');
    }

    public function test_destroy_archives_the_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'status' => UserStoryStatus::BACKLOG,
        ]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->deleteJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200);

        $this->assertDatabaseHas('user_stories', [
            'id' => $story->id,
            'status' => UserStoryStatus::ARCHIVED,
        ]);
    }
}
