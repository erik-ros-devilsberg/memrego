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
 * A story is in one sprint at most. Adding it to another sprint is refused
 * while its sprint runs (in progress or review); out of a proposed sprint it
 * moves only when the request confirms the move (`move`). Back to the backlog
 * always takes it out of its sprint. The same on both surfaces, when creating
 * a sprint, when changing its stories and on the story's own sprint picker.
 */
class StorySprintMoveTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create();
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function sprint(SprintStatus $status, string $name = 'Elsewhere'): Sprint
    {
        return Sprint::factory()->for($this->project)->create(['status' => $status, 'name' => $name]);
    }

    private function storyIn(?Sprint $sprint, UserStoryStatus $status = UserStoryStatus::SHAPING): UserStory
    {
        return UserStory::factory()->for($this->project)->create(['sprint_id' => $sprint?->id, 'status' => $status]);
    }

    private function asAgent(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken);
    }

    /** @return array<string, mixed> */
    private function newSprint(UserStory $story, array $extra = []): array
    {
        return ['slug' => 'next', 'name' => 'Next', 'start_date' => '2026-12-07', 'end_date' => '2026-12-11', 'stories' => [$story->slug]] + $extra;
    }

    public function test_a_story_in_a_running_sprint_is_refused_naming_it(): void
    {
        foreach ([SprintStatus::IN_PROGRESS, SprintStatus::REVIEW] as $status) {
            $running = $this->sprint($status, "Running {$status->value}");
            $story = $this->storyIn($running, UserStoryStatus::IN_SPRINT);

            foreach (['human' => "/api/projects/{$this->project->slug}/sprints", 'agent' => "/api/agent/v1/projects/{$this->project->slug}/sprints"] as $surface => $url) {
                $client = $surface === 'agent' ? $this->asAgent() : $this->actingAs($this->owner);
                $client->postJson($url, $this->newSprint($story, ['move' => true]))
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors(['stories' => "Running {$status->value}"]);
            }

            $this->assertSame($running->id, $story->fresh()->sprint_id);
        }
        $this->assertSame(0, Sprint::where('slug', 'next')->count());
    }

    public function test_a_story_in_a_proposed_sprint_needs_the_move_confirmed(): void
    {
        $proposed = $this->sprint(SprintStatus::PROPOSED, 'Planned');
        $story = $this->storyIn($proposed);

        $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->slug}/sprints", $this->newSprint($story))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['move' => 'Planned']);
        $this->asAgent()->postJson("/api/agent/v1/projects/{$this->project->slug}/sprints", $this->newSprint($story))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['move' => 'Planned']);

        // Cancel changes nothing.
        $this->assertSame($proposed->id, $story->fresh()->sprint_id);
        $this->assertSame(0, Sprint::where('slug', 'next')->count());
    }

    public function test_a_confirmed_move_takes_the_story_to_the_new_sprint(): void
    {
        $proposed = $this->sprint(SprintStatus::PROPOSED, 'Planned');
        $story = $this->storyIn($proposed);

        $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->slug}/sprints", $this->newSprint($story, ['move' => true]))
            ->assertCreated();

        $story->refresh();
        $this->assertSame(Sprint::where('slug', 'next')->value('id'), $story->sprint_id);
        $this->assertSame(UserStoryStatus::SHAPING, $story->status);
        $this->assertSame(0, $proposed->stories()->count());
    }

    public function test_an_agent_moves_a_story_out_of_a_proposed_sprint_when_it_asks(): void
    {
        $proposed = $this->sprint(SprintStatus::PROPOSED, 'Planned');
        $story = $this->storyIn($proposed);
        $target = $this->sprint(SprintStatus::PROPOSED, 'Target');

        $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$target->slug}", ['stories' => [$story->slug]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['move' => 'Planned']);
        $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$target->slug}", ['stories' => [$story->slug], 'move' => true])
            ->assertOk();

        $this->assertSame($target->id, $story->fresh()->sprint_id);
        $this->assertSame(UserStoryStatus::SHAPING, $story->fresh()->status);
    }

    public function test_changing_a_sprints_stories_follows_the_same_rules(): void
    {
        $running = $this->sprint(SprintStatus::IN_PROGRESS, 'Running');
        $story = $this->storyIn($running, UserStoryStatus::IN_SPRINT);
        $target = $this->sprint(SprintStatus::PROPOSED, 'Target');

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$target->slug}", ['stories' => [$story->slug], 'move' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stories' => 'Running']);

        $this->assertSame($running->id, $story->fresh()->sprint_id);
    }

    public function test_the_story_page_picker_follows_the_same_rules(): void
    {
        $running = $this->sprint(SprintStatus::IN_PROGRESS, 'Running');
        $proposed = $this->sprint(SprintStatus::PROPOSED, 'Planned');
        $target = $this->sprint(SprintStatus::PROPOSED, 'Target');
        $inRunning = $this->storyIn($running, UserStoryStatus::IN_SPRINT);
        $inProposed = $this->storyIn($proposed);
        $plan = fn (UserStory $story, array $body) => $this->actingAs($this->owner)
            ->putJson(route('api.projects.stories.sprint', [$this->project, $story]), $body);

        $plan($inRunning, ['sprint' => $target->slug, 'move' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sprint' => 'Running']);
        $plan($inProposed, ['sprint' => $target->slug])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['move' => 'Planned']);
        $this->assertSame($proposed->id, $inProposed->fresh()->sprint_id);

        $plan($inProposed, ['sprint' => $target->slug, 'move' => true])
            ->assertOk()
            ->assertJsonPath('data.sprint.slug', $target->slug)
            ->assertJsonPath('data.status', UserStoryStatus::SHAPING);
    }

    public function test_a_story_in_a_running_sprint_goes_back_to_the_backlog_out_of_it(): void
    {
        $running = $this->sprint(SprintStatus::IN_PROGRESS, 'Running');
        $picked = $this->storyIn($running, UserStoryStatus::IN_SPRINT);
        $human = $this->storyIn($running, UserStoryStatus::IN_SPRINT);
        $agent = $this->storyIn($running, UserStoryStatus::IN_SPRINT);

        $this->actingAs($this->owner)->putJson(route('api.projects.stories.sprint', [$this->project, $picked]), ['sprint' => null])->assertOk();
        $this->actingAs($this->owner)->patchJson(route('projects.stories.update', [$this->project, $human]), ['status' => 'backlog'])->assertOk();
        $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/stories/{$agent->slug}", ['status' => 'backlog'])->assertOk();

        foreach ([$picked, $human, $agent] as $story) {
            $this->assertNull($story->fresh()->sprint_id);
            $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
        }
    }

    public function test_a_reopened_story_leaves_its_sprint(): void
    {
        $done = $this->sprint(SprintStatus::DONE, 'Done');
        $story = $this->storyIn($done, UserStoryStatus::DONE);

        $this->actingAs($this->owner)->patchJson(route('projects.stories.update', [$this->project, $story]), ['status' => 'backlog', 'reopen' => true])->assertOk();

        $this->assertNull($story->fresh()->sprint_id);
    }
}
