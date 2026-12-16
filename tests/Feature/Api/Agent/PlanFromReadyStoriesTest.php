<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Agents plan sprints only from stories a product owner marked ready, and only a
 * person marks them: an agent acts as its human, but this is that human's word.
 */
class PlanFromReadyStoriesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function asAgent(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken);
    }

    private function url(string $path = ''): string
    {
        return "/api/agent/v1/projects/{$this->project->slug}{$path}";
    }

    private function story(UserStoryStatus $status, string $slug): UserStory
    {
        return UserStory::factory()->create(['project_id' => $this->project->id, 'status' => $status, 'slug' => $slug]);
    }

    /** @param list<string> $stories */
    private function createSprint(array $stories): TestResponse
    {
        return $this->asAgent()->postJson($this->url('/sprints'), [
            'slug' => 'planned', 'name' => 'Planned', 'start_date' => '2026-11-09', 'end_date' => '2026-11-13', 'stories' => $stories,
        ]);
    }

    public function test_an_agent_cannot_create_a_ready_story(): void
    {
        $this->asAgent()->postJson($this->url('/stories'), ['slug' => 'new', 'title' => 'New', 'status' => UserStoryStatus::READY])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(0, UserStory::count());
    }

    public function test_an_agent_cannot_mark_a_story_ready_even_for_a_product_owner(): void
    {
        $story = $this->story(UserStoryStatus::BACKLOG, 'waiting');

        $this->asAgent()->patchJson($this->url("/stories/{$story->slug}"), ['status' => UserStoryStatus::READY])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
    }

    public function test_an_agent_may_edit_a_ready_story_and_it_stays_ready(): void
    {
        $story = $this->story(UserStoryStatus::READY, 'ready-one');

        $this->asAgent()->patchJson($this->url("/stories/{$story->slug}"), ['title' => 'Sharper', 'status' => UserStoryStatus::READY])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::READY);
    }

    public function test_an_agent_may_take_the_mark_away(): void
    {
        $story = $this->story(UserStoryStatus::READY, 'ready-one');

        $this->asAgent()->patchJson($this->url("/stories/{$story->slug}"), ['status' => UserStoryStatus::BACKLOG])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::BACKLOG);
    }

    public function test_an_agent_reads_which_stories_are_ready(): void
    {
        $this->story(UserStoryStatus::READY, 'ready-one');
        $this->story(UserStoryStatus::BACKLOG, 'waiting');

        $this->asAgent()->getJson($this->url('/stories?status=ready'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'ready-one')
            ->assertJsonPath('data.0.status', UserStoryStatus::READY);
    }

    public function test_an_agent_creates_a_sprint_from_ready_stories(): void
    {
        $this->story(UserStoryStatus::READY, 'ready-one');

        $this->createSprint(['ready-one'])->assertCreated()->assertJsonPath('data.stories.0.slug', 'ready-one');
    }

    /** @return array<string, array{string}> */
    public static function notReady(): array
    {
        return [
            'backlog' => [UserStoryStatus::BACKLOG],
            'shaping' => [UserStoryStatus::SHAPING],
            'in sprint' => [UserStoryStatus::IN_SPRINT],
            'done' => [UserStoryStatus::DONE],
            'archived' => [UserStoryStatus::ARCHIVED],
        ];
    }

    #[DataProvider('notReady')]
    public function test_a_sprint_with_a_story_that_is_not_ready_is_refused_whole(UserStoryStatus $status): void
    {
        $this->story(UserStoryStatus::READY, 'ready-one');
        $this->story($status, 'waiting');

        $response = $this->createSprint(['ready-one', 'waiting'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stories');

        $this->assertStringContainsString('waiting', $response->json('errors.stories.0'));
        $this->assertStringNotContainsString('ready-one', $response->json('errors.stories.0'));
        $this->assertSame(0, Sprint::count());
    }

    public function test_adding_a_story_that_is_not_ready_to_a_sprint_is_refused(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'name' => 'Before']);
        $this->story(UserStoryStatus::BACKLOG, 'waiting');

        $this->asAgent()->patchJson($this->url("/sprints/{$sprint->slug}"), ['name' => 'After', 'stories' => ['waiting']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stories');

        $this->assertSame('Before', $sprint->fresh()->name);
        $this->assertSame(0, $sprint->stories()->count());
    }

    public function test_stories_already_in_the_sprint_are_left_alone(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $running = $this->story(UserStoryStatus::IN_SPRINT, 'running');
        $sprint->stories()->save($running);
        $this->story(UserStoryStatus::READY, 'ready-one');

        $this->asAgent()->patchJson($this->url("/sprints/{$sprint->slug}"), ['stories' => ['running', 'ready-one']])
            ->assertOk()
            ->assertJsonCount(2, 'data.stories');
    }

    public function test_an_agent_moves_only_a_ready_story_to_in_sprint(): void
    {
        $ready = $this->story(UserStoryStatus::READY, 'ready-one');
        $waiting = $this->story(UserStoryStatus::BACKLOG, 'waiting');

        $this->asAgent()->patchJson($this->url("/stories/{$waiting->slug}"), ['status' => UserStoryStatus::IN_SPRINT])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->asAgent()->patchJson($this->url("/stories/{$ready->slug}"), ['status' => UserStoryStatus::IN_SPRINT])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::IN_SPRINT);
    }

    public function test_the_dashboard_is_not_held_to_it(): void
    {
        $this->story(UserStoryStatus::BACKLOG, 'waiting');
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->slug}/sprints", [
            'slug' => 'planned', 'name' => 'Planned', 'start_date' => '2026-11-09', 'end_date' => '2026-11-13', 'stories' => ['waiting'],
        ])->assertCreated();
    }
}
