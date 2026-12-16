<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every path that changes a story's status keeps its requests in step: `done`
 * while the story is done, `promoted` otherwise.
 */
class RequestsFollowStoryStatusTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function storyWithRequest(UserStoryStatus $storyStatus, string $requestStatus): array
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => $storyStatus]);
        $request = Submission::factory()->create([
            'project_id' => $this->project->id,
            'user_story_id' => $story->id,
            'status' => $requestStatus,
        ]);

        return [$story, $request];
    }

    private function asAgent(): self
    {
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_human_accept_and_reopen(): void
    {
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::IN_SPRINT, SubmissionStatus::PROMOTED);
        $url = "/api/projects/{$this->project->slug}/stories/{$story->slug}";

        $this->actingAs($this->owner)->patchJson("{$url}/accept")->assertStatus(200);
        $this->assertSame(SubmissionStatus::DONE, $request->fresh()->status);

        $this->actingAs($this->owner)->patchJson($url, ['status' => UserStoryStatus::BACKLOG, 'reopen' => true])
            ->assertStatus(200);
        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_a_hand_set_status_lasts_until_the_story_moves(): void
    {
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::BACKLOG, SubmissionStatus::PROMOTED);
        $base = "/api/projects/{$this->project->slug}";

        $this->actingAs($this->owner)->postJson("{$base}/submissions/{$request->id}/decline")->assertOk();
        $this->actingAs($this->owner)->patchJson("{$base}/stories/{$story->slug}", ['title' => 'Renamed'])->assertOk();
        $this->assertSame(SubmissionStatus::DECLINED, $request->fresh()->status);

        $this->actingAs($this->owner)->patchJson("{$base}/stories/{$story->slug}", ['status' => UserStoryStatus::SHAPING])->assertOk();
        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
        $this->assertSame($story->id, $request->fresh()->user_story_id);
    }

    public function test_human_archive_of_a_done_story_sends_requests_back_to_promoted(): void
    {
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);

        $this->actingAs($this->owner)
            ->deleteJson("/api/projects/{$this->project->slug}/stories/{$story->slug}")
            ->assertStatus(200);

        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_agent_archive_of_a_done_story(): void
    {
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);
        $url = "/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}";

        $this->asAgent()->deleteJson($url)->assertStatus(200);
        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_closing_a_sprint_leaves_requests_with_their_stories(): void
    {
        // Close marks nothing done: accepted stories' requests stay done, and a
        // story sent back to the backlog keeps its requests promoted.
        [$accepted, $doneRequest] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);
        [$unfinished, $openRequest] = $this->storyWithRequest(UserStoryStatus::IN_SPRINT, SubmissionStatus::PROMOTED);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::REVIEW]);
        $sprint->stories()->saveMany([$accepted, $unfinished]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/close")
            ->assertStatus(200);

        $this->assertSame(SubmissionStatus::DONE, $doneRequest->fresh()->status);
        $this->assertSame(SubmissionStatus::PROMOTED, $openRequest->fresh()->status);
    }

    public function test_cancelling_a_sprint_sends_done_requests_back_to_promoted(): void
    {
        // The cancel cascade returns even done stories to the backlog.
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $sprint->stories()->save($story);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/cancel", ['stories' => [$story->slug => 'backlog']])
            ->assertStatus(200);

        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_an_agent_reopening_a_story_out_of_its_sprint_keeps_requests_in_step(): void
    {
        [$story, $request] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $sprint->stories()->save($story);

        $this->asAgent()
            ->patchJson("/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}", ['status' => 'backlog', 'reopen' => true])
            ->assertStatus(200);
        $this->asAgent()
            ->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$sprint->slug}", [
                'status' => SprintStatus::CANCELLED,
            ])
            ->assertStatus(200);

        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_attaching_a_done_story_makes_the_request_done_on_both_surfaces(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => UserStoryStatus::DONE]);
        [$viaSession, $viaAgent] = Submission::factory()->count(2)->create(['project_id' => $this->project->id]);

        $this->actingAs($this->owner)
            ->putJson("/api/projects/{$this->project->slug}/submissions/{$viaSession->id}/story", ['user_story_id' => $story->id])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::DONE);

        $this->app['auth']->forgetGuards();

        $this->asAgent()
            ->putJson("/api/agent/v1/projects/{$this->project->slug}/submissions/{$viaAgent->id}/story", ['user_story_id' => $story->id])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::DONE);
    }

    public function test_detaching_a_done_story_returns_the_request_to_new(): void
    {
        [, $request] = $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);

        $this->actingAs($this->owner)
            ->deleteJson("/api/projects/{$this->project->slug}/submissions/{$request->id}/story")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::NEW);
    }

    public function test_the_queue_filters_on_done(): void
    {
        $this->storyWithRequest(UserStoryStatus::DONE, SubmissionStatus::DONE);
        $this->storyWithRequest(UserStoryStatus::IN_SPRINT, SubmissionStatus::PROMOTED);

        $this->actingAs($this->owner)
            ->getJson("/api/projects/{$this->project->slug}/submissions?status=done")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', SubmissionStatus::DONE);
    }
}
