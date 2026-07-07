<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent submissions surface: full CRUD gated by token abilities, with a
 * blanket project-wide queue and powers (triage via update, hard delete) that
 * deliberately exceed the capture-only human surface.
 */
class SubmissionControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A token whose owner holds the given role on the project (product-owner by
     * default — sees the whole queue and may triage/hard-delete). Authorization
     * on the agent surface is the owner's own; role rules live in
     * OwnerAuthorizationTest.
     */
    private function agentToken(Project $project, string $action, string $role = 'product-owner'): string
    {
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => $role]);

        return $agent->createToken('agent', ["project:{$project->slug}:submissions:{$action}"])->plainTextToken;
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

    public function test_missing_ability_returns_403(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        $token = $agent->createToken('agent', ["project:{$project->slug}:stories:read"])->plainTextToken;

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
            ->assertStatus(403);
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

    public function test_read_token_cannot_write(): void
    {
        $project = Project::factory()->create();
        $token = $this->agentToken($project, 'read');

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/submissions", [
                'type' => SubmissionType::BUG,
                'title' => 'Nope',
                'body' => 'read tokens cannot create',
            ])
            ->assertStatus(403);
    }

    public function test_store_creates_and_stamps_owning_human(): void
    {
        $project = Project::factory()->create();
        $agent = User::factory()->create();
        $project->users()->attach($agent->id, ['role' => 'product-owner']);
        $token = $agent->createToken('agent', ["project:{$project->slug}:submissions:write"])->plainTextToken;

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

        // Triage: the agent surface can move a submission out of `new` — a power
        // the capture-only human surface does not have.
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
