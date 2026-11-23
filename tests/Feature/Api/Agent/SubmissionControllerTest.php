<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent submissions surface: full CRUD gated by the token owner's role. Update
 * (content and triage) matches the human surface; hard delete exceeds it.
 */
class SubmissionControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A token whose owner holds the given role on the project (product-owner by
     * default — sees the whole queue and may triage/hard-delete). Tokens carry
     * only a project scope now, so the $action arg no longer shapes the token
     * (kept for call-site brevity); what the agent may do is decided by the
     * owner's role. Role rules live in OwnerAuthorizationTest.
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

    public function test_index_returns_whole_project_queue_regardless_of_owner(): void
    {
        $project = Project::factory()->create();
        // Filed by three different humans — the agent still sees them all.
        Submission::factory()->count(3)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_index_payload_is_lean(): void
    {
        $project = Project::factory()->create();
        Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions")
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
            ->getJson("/api/agent/v1/projects/{$b->slug}/submissions")
            ->assertStatus(403);
    }

    public function test_show_returns_a_submission(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonMissingPath('data.can');
    }

    public function test_store_creates_and_stamps_owning_human(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'product-owner']);
        $token = $agent->createToken('agent', ["project:{$project->id}"])->plainTextToken;

        $this->asAgent($token)
            ->postJson("/api/agent/v1/projects/{$project->slug}/submissions", [
                'type' => SubmissionType::FEATURE,
                'title' => 'Filed by agent',
                'body' => 'a request the agent captured',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', SubmissionStatus::NEW)
            ->assertJsonMissingPath('data.can');

        $this->assertDatabaseHas('submissions', [
            'project_id' => $project->id,
            'user_id' => $agent->id,
            'title' => 'Filed by agent',
            'status' => SubmissionStatus::NEW,
        ]);
    }

    public function test_a_promoted_submission_stays_editable_for_its_content(): void
    {
        // Triage no longer freezes the record: the content stays correctable.
        $project = Project::factory()->create();
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}", [
                'title' => 'Rewritten after the fact',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Rewritten after the fact');
    }

    public function test_a_story_on_another_project_is_rejected_without_leaking_it(): void
    {
        $project = Project::factory()->create();
        $elsewhere = UserStory::factory()->create(); // its own project
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $response = $this->asAgent($token)
            ->putJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}/story", [
                'user_story_id' => $elsewhere->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_story_id');

        // The message must not distinguish "wrong project" from "does not exist".
        $this->assertStringNotContainsString($elsewhere->slug, $response->getContent());
        $this->assertStringNotContainsString('project', strtolower($response->json('errors.user_story_id.0')));
    }

    public function test_index_and_show_expose_the_covering_story_block(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $linked = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $story->id,
        ]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$linked->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.user_story.slug', $story->slug)
            ->assertJsonPath('data.user_story.title', $story->title)
            ->assertJsonPath('data.user_story.status', $story->status);

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('data.0.user_story.slug', $story->slug);
    }

    public function test_the_covering_story_block_is_null_when_unlinked(): void
    {
        $project = Project::factory()->create();
        Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        // The key is always present so a client can render off it unconditionally.
        $response = $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions")
            ->assertStatus(200);

        $this->assertArrayHasKey('user_story', $response->json('data.0'));
        $this->assertNull($response->json('data.0.user_story'));
    }

    public function test_destroy_hard_deletes(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->deleteJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('submissions', ['id' => $submission->id]);
    }

    // --- triage: status follows the attached story -------------------------

    public function test_triage_endpoints_move_the_status_with_the_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');
        $base = "/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}";

        $this->asAgent($token)->putJson("{$base}/story", ['user_story_id' => $story->id])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED)
            ->assertJsonPath('data.user_story.slug', $story->slug)
            ->assertJsonMissingPath('data.can');

        $this->asAgent($token)->deleteJson("{$base}/story")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::NEW)
            ->assertJsonPath('data.user_story', null);

        $this->asAgent($token)->postJson("{$base}/decline")
            ->assertStatus(200)->assertJsonPath('data.status', SubmissionStatus::DECLINED);
        $this->asAgent($token)->postJson("{$base}/reopen")
            ->assertStatus(200)->assertJsonPath('data.status', SubmissionStatus::NEW);
    }

    public function test_a_stakeholder_owner_cannot_triage_their_own_submission(): void
    {
        // Triage is the product owner's call, even on a submission the caller
        // filed and may otherwise edit.
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'stakeholder']);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $agent->id,
        ]);
        $token = $agent->createToken('agent', ["project:{$project->id}"])->plainTextToken;
        $base = "/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}";

        $this->asAgent($token)->patchJson($base, ['title' => 'Clearer title'])->assertStatus(200);

        $this->asAgent($token)->putJson("{$base}/story", ['user_story_id' => $story->id])->assertStatus(403);
        $this->asAgent($token)->deleteJson("{$base}/story")->assertStatus(403);
        $this->asAgent($token)->postJson("{$base}/decline")->assertStatus(403);
        $this->asAgent($token)->postJson("{$base}/reopen")->assertStatus(403);
        $this->asAgent($token)->postJson("{$base}/done")->assertStatus(403);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'status' => SubmissionStatus::NEW,
            'user_story_id' => null,
        ]);
    }

    public function test_patch_refuses_status_and_story(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => SubmissionStatus::PROMOTED,
                'user_story_id' => $story->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status', 'user_story_id']);
    }

    // --- filters and search -------------------------------------------------

    public function test_index_active_status_hides_done_and_declined(): void
    {
        $project = Project::factory()->create();
        foreach (SubmissionStatus::all() as $status) {
            Submission::factory()->create(['project_id' => $project->id, 'status' => $status]);
        }
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions?status=active")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_index_pages_when_asked_and_lists_everything_otherwise(): void
    {
        $project = Project::factory()->create();
        Submission::factory()->count(3)->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');
        $url = "/api/agent/v1/projects/{$project->slug}/submissions";

        $this->asAgent($token)->getJson("{$url}?page=2&per_page=2")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->asAgent($token)->getJson($url)
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('meta');
    }

    public function test_decline_takes_a_reason_and_reopen_clears_it(): void
    {
        $project = Project::factory()->create();
        $s = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');
        $url = "/api/agent/v1/projects/{$project->slug}/submissions/{$s->id}";

        $this->asAgent($token)->postJson("{$url}/decline", ['reason' => 'Duplicate of #3'])
            ->assertOk()
            ->assertJsonPath('data.decline_reason', 'Duplicate of #3');

        $this->asAgent($token)->postJson("{$url}/reopen")
            ->assertOk()
            ->assertJsonPath('data.decline_reason', null);
    }

    public function test_an_agent_sets_every_status_on_a_promoted_request_and_the_story_stays(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::PROMOTED,
            'user_story_id' => $story->id,
        ]);
        $token = $this->agentToken($project, 'write');
        $url = "/api/agent/v1/projects/{$project->slug}/submissions/{$s->id}";

        foreach (['decline' => SubmissionStatus::DECLINED, 'reopen' => SubmissionStatus::NEW, 'done' => SubmissionStatus::DONE] as $action => $status) {
            $this->asAgent($token)->postJson("{$url}/{$action}")
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }
        $this->assertSame($story->id, $s->fresh()->user_story_id);
    }

    public function test_index_filters_by_status_type_and_search(): void
    {
        $project = Project::factory()->create();
        Submission::factory()->bug()->create(['project_id' => $project->id, 'title' => 'Login bug']);
        Submission::factory()->bug()->create(['project_id' => $project->id, 'title' => 'Crash', 'status' => SubmissionStatus::DECLINED]);
        Submission::factory()->feature()->create(['project_id' => $project->id, 'title' => 'Login with SSO']);
        $token = $this->agentToken($project, 'read');
        $url = "/api/agent/v1/projects/{$project->slug}/submissions";

        $this->asAgent($token)->getJson("{$url}?type=bug")->assertStatus(200)->assertJsonCount(2, 'data');
        $this->asAgent($token)->getJson("{$url}?status=declined")->assertStatus(200)->assertJsonCount(1, 'data');
        $this->asAgent($token)->getJson("{$url}?q=login&type=feature")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Login with SSO');
    }

    public function test_a_stakeholders_search_covers_everyones_requests(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'stakeholder']);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $agent->id, 'title' => 'Mine: login']);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Theirs: login']);
        $token = $agent->createToken('agent', ["project:{$project->id}"])->plainTextToken;

        $this->asAgent($token)->getJson("/api/agent/v1/projects/{$project->slug}/submissions?q=login")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }
}
