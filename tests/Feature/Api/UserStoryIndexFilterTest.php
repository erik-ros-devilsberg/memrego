<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserStoryIndexFilterTest extends TestCase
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

    private function story(string $status, array $attributes = []): UserStory
    {
        return UserStory::factory()->for($this->project)->create(['status' => $status] + $attributes);
    }

    private function index(array $query = [])
    {
        return $this->actingAs($this->owner)->getJson(route('projects.stories.index', ['project' => $this->project] + $query));
    }

    public function test_without_filters_every_story_comes_back(): void
    {
        foreach (UserStoryStatus::all() as $status) {
            $this->story($status);
        }

        $this->index()->assertOk()->assertJsonCount(count(UserStoryStatus::all()), 'data');
    }

    public function test_active_means_backlog_shaping_and_in_sprint(): void
    {
        foreach (UserStoryStatus::all() as $status) {
            $this->story($status, ['slug' => "s-{$status}"]);
        }

        $slugs = collect($this->index(['status' => 'active'])->assertOk()->json('data'))->pluck('slug')->sort()->values()->all();

        $this->assertSame(['s-backlog', 's-in_sprint', 's-shaping'], $slugs);
    }

    public function test_a_single_status_filters_to_it(): void
    {
        $this->story(UserStoryStatus::ARCHIVED, ['slug' => 'gone']);
        $this->story(UserStoryStatus::BACKLOG);

        $this->index(['status' => UserStoryStatus::ARCHIVED])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'gone');
    }

    public function test_search_matches_title_slug_or_description_literally(): void
    {
        $this->story(UserStoryStatus::BACKLOG, ['slug' => 'a-one', 'title' => 'Sprint board']);
        $this->story(UserStoryStatus::BACKLOG, ['slug' => 'b-two', 'title' => 'Other', 'description' => 'mentions the BOARD']);
        $this->story(UserStoryStatus::BACKLOG, ['slug' => 'board-three', 'title' => 'Third']);
        $this->story(UserStoryStatus::BACKLOG, ['slug' => 'c-four', 'title' => '100% done']);

        $this->index(['q' => 'board'])->assertOk()->assertJsonCount(3, 'data');
        $this->index(['q' => '%'])->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_paging_is_opt_in(): void
    {
        foreach (range(1, 5) as $i) {
            $this->story(UserStoryStatus::BACKLOG, ['slug' => "story-{$i}"]);
        }

        $this->index()->assertOk()->assertJsonCount(5, 'data')->assertJsonMissingPath('meta.total');

        $this->index(['page' => 2, 'per_page' => 2])
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'story-3')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.can_create', true);
    }

    public function test_stories_carry_their_request_count(): void
    {
        $story = $this->story(UserStoryStatus::BACKLOG);
        Submission::factory()->for($this->project)->count(2)->create(['user_story_id' => $story->id, 'status' => 'promoted']);

        $this->index()->assertOk()->assertJsonPath('data.0.request_count', 2);
        $this->actingAs($this->owner)
            ->getJson(route('projects.stories.show', [$this->project, $story]))
            ->assertOk()
            ->assertJsonPath('data.request_count', 2);
    }

    public function test_the_agent_index_filters_the_same_way(): void
    {
        $this->story(UserStoryStatus::ARCHIVED);
        $this->story(UserStoryStatus::BACKLOG, ['title' => 'Find me']);
        $token = $this->owner->createToken('agent', ["project:{$this->project->slug}"])->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/agent/projects/{$this->project->slug}/stories?status=active&q=find")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
