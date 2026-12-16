<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionComment;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Agents read a request's comments (the product owner talks to them there)
 * through their own endpoint, newest first, and see the count on every request
 * read. They never write one.
 */
class SubmissionCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function asAgent(User $user, Project $project): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($user, 'agent', [$project])->plainTextToken);
    }

    private function comment(Submission $submission, ?User $author, string $body, string $at): SubmissionComment
    {
        $comment = $submission->comments()->create(['user_id' => $author?->id, 'body' => $body]);
        $comment->forceFill(['created_at' => $at])->save();

        return $comment;
    }

    public function test_an_agent_lists_the_comments_newest_first(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);
        $this->comment($submission, $owner, 'First', '2026-10-01 10:00:00');
        $this->comment($submission, null, 'From someone gone', '2026-10-02 10:00:00');

        $this->asAgent($this->member('developer', $project), $project)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}/comments")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'From someone gone')
            ->assertJsonPath('data.0.author', null)
            ->assertJsonPath('data.1.body', 'First')
            ->assertJsonPath('data.1.author.name', $owner->name)
            ->assertJsonPath('data.1.edited', false)
            ->assertJsonMissingPath('data.1.can');
    }

    public function test_every_agent_request_read_carries_the_comment_count(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $this->comment($submission, null, 'One', '2026-10-01 10:00:00');
        $agent = $this->asAgent($this->member('stakeholder', $project), $project);

        $agent->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.comment_count', 1);
        $agent->getJson("/api/agent/v1/projects/{$project->slug}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.comment_count', 1);
    }

    public function test_a_request_of_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $other = Submission::factory()->create(['project_id' => Project::factory()->create()->id]);

        $this->asAgent($this->member('developer', $project), $project)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$other->id}/comments")
            ->assertNotFound();
    }

    public function test_a_token_for_another_project_is_forbidden(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $elsewhere = Project::factory()->create();

        $this->asAgent($this->member('developer', $elsewhere), $elsewhere)
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}/comments")
            ->assertForbidden();
    }

    public function test_an_agent_cannot_add_a_comment(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);

        $this->asAgent($this->member('product-owner', $project), $project)
            ->postJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}/comments", ['body' => 'Hi'])
            ->assertMethodNotAllowed();
        $this->assertSame(0, SubmissionComment::count());
    }
}
