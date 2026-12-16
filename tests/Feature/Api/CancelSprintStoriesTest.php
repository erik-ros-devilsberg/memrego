<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cancelling a sprint empties it. In the dashboard the user chooses per story:
 * archive it or send it back to the backlog. An agent cancels only a sprint
 * with no stories left: it sends each back to the backlog or archives it
 * first. Archiving a story takes it out of an open sprint.
 */
class CancelSprintStoriesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private Sprint $sprint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create();
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
        $this->sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS]);
    }

    private function story(string $slug): UserStory
    {
        return UserStory::factory()->for($this->project)->create(['slug' => $slug, 'sprint_id' => $this->sprint->id, 'status' => UserStoryStatus::IN_SPRINT]);
    }

    private function cancel(array $body = [])
    {
        return $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$this->sprint->slug}/cancel", $body);
    }

    private function asAgent(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken);
    }

    public function test_the_user_chooses_archive_or_backlog_per_story(): void
    {
        $kept = $this->story('01-kept');
        $dropped = $this->story('02-dropped');

        $this->cancel(['stories' => ['01-kept' => 'backlog', '02-dropped' => 'archive']])
            ->assertOk()
            ->assertJsonPath('data.status', SprintStatus::CANCELLED)
            ->assertJsonCount(0, 'data.stories')
            ->assertJsonPath('stories.0.status', UserStoryStatus::BACKLOG)
            ->assertJsonPath('stories.1.status', UserStoryStatus::ARCHIVED);

        $this->assertSame(UserStoryStatus::BACKLOG, $kept->fresh()->status);
        $this->assertSame(UserStoryStatus::ARCHIVED, $dropped->fresh()->status);
        $this->assertNull($kept->fresh()->sprint_id);
        $this->assertNull($dropped->fresh()->sprint_id);
    }

    public function test_every_story_needs_a_choice(): void
    {
        $this->story('01-kept');
        $this->story('02-unchosen');

        $this->cancel(['stories' => ['01-kept' => 'backlog']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stories' => '02-unchosen']);
        $this->cancel(['stories' => ['01-kept' => 'backlog', '02-unchosen' => 'delete']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stories.02-unchosen');

        $this->assertSame(SprintStatus::IN_PROGRESS, $this->sprint->fresh()->status);
        $this->assertSame(2, $this->sprint->stories()->count());
    }

    public function test_a_sprint_without_stories_cancels_without_choices(): void
    {
        $this->cancel()->assertOk()->assertJsonPath('data.status', SprintStatus::CANCELLED);
    }

    public function test_an_agent_cannot_cancel_a_sprint_that_still_has_stories(): void
    {
        $this->story('01-left');
        $url = "/api/agent/v1/projects/{$this->project->slug}/sprints/{$this->sprint->slug}";

        $this->asAgent()->patchJson($url, ['status' => 'cancelled'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'back to the backlog or archive']);

        $this->assertSame(SprintStatus::IN_PROGRESS, $this->sprint->fresh()->status);
    }

    public function test_an_agent_empties_the_sprint_first_then_cancels_it(): void
    {
        $this->story('01-back');
        $this->story('02-gone');
        $base = "/api/agent/v1/projects/{$this->project->slug}";

        $this->asAgent()->patchJson("{$base}/stories/01-back", ['status' => 'backlog'])->assertOk();
        $this->asAgent()->patchJson("{$base}/stories/02-gone", ['status' => 'archived'])->assertOk();
        $this->asAgent()->patchJson("{$base}/sprints/{$this->sprint->slug}", ['status' => 'cancelled'])->assertOk();

        $this->assertSame(SprintStatus::CANCELLED, $this->sprint->fresh()->status);
        $this->assertSame(0, $this->sprint->stories()->count());
    }

    public function test_archiving_keeps_an_accepted_story_in_its_closed_sprint(): void
    {
        $closed = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::DONE]);
        $story = UserStory::factory()->for($this->project)->create(['sprint_id' => $closed->id, 'status' => UserStoryStatus::DONE]);

        $this->actingAs($this->owner)->deleteJson(route('projects.stories.destroy', [$this->project, $story]))->assertOk();

        $this->assertSame($closed->id, $story->fresh()->sprint_id);
    }

    public function test_a_cancelled_sprint_proposed_again_has_no_stories(): void
    {
        $this->story('01-a');
        $this->cancel(['stories' => ['01-a' => 'backlog']])->assertOk();

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$this->sprint->slug}", ['status' => 'proposed'])
            ->assertOk()
            ->assertJsonCount(0, 'data.stories');
    }
}
