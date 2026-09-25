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

        return $agent->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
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
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_index_payload_is_lean(): void
    {
        $project = Project::factory()->create();
        Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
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
            ->getJson("/api/agent/projects/{$b->slug}/submissions")
            ->assertStatus(403);
    }

    public function test_show_returns_a_submission(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonMissingPath('data.can');
    }

    public function test_store_creates_and_stamps_owning_human(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'product-owner']);
        $token = $agent->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/submissions", [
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

    public function test_update_can_triage_status(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::NEW,
        ]);
        $token = $this->agentToken($project, 'write');

        // Triage: a product owner's agent can move a submission out of `new`.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => SubmissionStatus::PROMOTED,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
    }

    public function test_update_rejects_an_unknown_status(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => 'nonsense',
            ])
            ->assertStatus(422);
    }

    public function test_update_links_a_covering_story_while_promoting(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::NEW,
        ]);
        $token = $this->agentToken($project, 'write');

        // Triage in one request: accept the request and record what answers it.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => SubmissionStatus::PROMOTED,
                'user_story_id' => $story->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED)
            ->assertJsonPath('data.user_story.slug', $story->slug);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'user_story_id' => $story->id,
        ]);
    }

    public function test_update_links_without_changing_status(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::NEW,
        ]);
        $token = $this->agentToken($project, 'write');

        // The two fields are independent — a link does not imply a promotion.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => $story->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::NEW);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'user_story_id' => $story->id,
            'status' => SubmissionStatus::NEW,
        ]);
    }

    public function test_update_promotes_without_a_link(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::NEW,
        ]);
        $token = $this->agentToken($project, 'write');

        // Nor does a promotion require the story to exist yet.
        $response = $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => SubmissionStatus::PROMOTED,
            ])
            ->assertStatus(200);

        $this->assertArrayHasKey('user_story', $response->json('data'));
        $this->assertNull($response->json('data.user_story'));
    }

    public function test_update_clears_the_link_with_an_explicit_null(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $story->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => null,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.user_story', null)
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'user_story_id' => null,
        ]);
    }

    public function test_the_link_stays_correctable_after_triage(): void
    {
        // Pointing at the wrong story is a mistake you only discover later, so
        // the link stays fixable after the submission has left `new`.
        $project = Project::factory()->create();
        $wrong = UserStory::factory()->create(['project_id' => $project->id]);
        $right = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $wrong->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => $right->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.user_story.slug', $right->slug);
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
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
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
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => $elsewhere->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_story_id');

        // The message must not distinguish "wrong project" from "does not exist".
        $this->assertStringNotContainsString($elsewhere->slug, $response->getContent());
        $this->assertStringNotContainsString('project', strtolower($response->json('errors.user_story_id.0')));
    }

    public function test_an_unknown_story_id_is_rejected(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $token = $this->agentToken($project, 'write');

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => 999999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('user_story_id');
    }

    public function test_a_stakeholder_owner_cannot_triage_their_own_submission(): void
    {
        // Triage (status and link) is the product owner's call — even on a
        // submission the caller filed and is otherwise allowed to edit.
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'stakeholder']);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $agent->id,
            'status' => SubmissionStatus::NEW,
        ]);
        $token = $agent->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        // The ordinary edit still works for them...
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'title' => 'Clearer title',
            ])
            ->assertStatus(200);

        // ...but neither triage field does: no self-promotion, no self-linking.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'status' => SubmissionStatus::PROMOTED,
            ])
            ->assertStatus(403);

        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}", [
                'user_story_id' => $story->id,
            ])
            ->assertStatus(403);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'status' => SubmissionStatus::NEW,
            'user_story_id' => null,
        ]);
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
            ->getJson("/api/agent/projects/{$project->slug}/submissions/{$linked->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.user_story.slug', $story->slug)
            ->assertJsonPath('data.user_story.title', $story->title)
            ->assertJsonPath('data.user_story.status', $story->status);

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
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
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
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
            ->deleteJson("/api/agent/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('submissions', ['id' => $submission->id]);
    }
}
