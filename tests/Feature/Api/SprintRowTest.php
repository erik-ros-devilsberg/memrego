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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One sprint row on every surface (index, show, every write): its stories by
 * id with their close outcome, no story copies. Show and every write also
 * answer the stories the sprint holds or moved, complete, and their requests,
 * so the SPA applies each to its own store.
 */
class SprintRowTest extends TestCase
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

    private function url(Sprint $sprint, string $action = ''): string
    {
        return "/api/projects/{$this->project->slug}/sprints/{$sprint->slug}".($action === '' ? '' : "/{$action}");
    }

    /** A sprint with one story (and one request on it) per given slug => status. */
    private function sprintWith(SprintStatus $status, array $stories): Sprint
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => $status]);
        foreach ($stories as $slug => $storyStatus) {
            $story = UserStory::factory()->for($this->project)->create(['slug' => $slug, 'status' => $storyStatus]);
            $sprint->stories()->attach($story);
            Submission::factory()->for($this->project)->create([
                'user_story_id' => $story->id,
                'status' => SubmissionStatus::PROMOTED,
            ]);
        }

        return $sprint;
    }

    public function test_index_show_and_a_write_return_the_same_row(): void
    {
        $sprint = $this->sprintWith(SprintStatus::PROPOSED, ['01-a' => UserStoryStatus::SHAPING]);

        $fromIndex = $this->actingAs($this->owner)->getJson("/api/projects/{$this->project->slug}/sprints")
            ->assertOk()->json('data.0');
        $fromShow = $this->getJson($this->url($sprint))->assertOk()->json('data');
        $fromWrite = $this->patchJson($this->url($sprint), ['name' => $sprint->name])->assertOk()->json('data');

        $this->assertSame($fromIndex, $fromShow);
        $this->assertSame($fromShow, $fromWrite);
    }

    public function test_the_row_names_its_stories_by_id_with_their_outcome_and_copies_none(): void
    {
        $sprint = $this->sprintWith(SprintStatus::PROPOSED, ['02-b' => UserStoryStatus::SHAPING, '01-a' => UserStoryStatus::SHAPING]);
        $ids = UserStory::orderBy('slug')->pluck('id')->all();

        $row = $this->actingAs($this->owner)->getJson($this->url($sprint))->assertOk()->json('data');

        $this->assertSame([['id' => $ids[0], 'outcome' => null], ['id' => $ids[1], 'outcome' => null]], $row['stories']);
        $this->assertArrayNotHasKey('definition_of_done', $row);
        $this->assertSame(2, $row['stories_count']);
        $this->assertArrayHasKey('closed_by', $row);
        $this->assertTrue(is_int($row['closed_by']) || $row['closed_by'] === null);
    }

    public function test_show_answers_the_stories_complete_and_their_requests(): void
    {
        $sprint = $this->sprintWith(SprintStatus::IN_PROGRESS, ['01-a' => UserStoryStatus::IN_SPRINT]);
        $story = UserStory::firstWhere('slug', '01-a');

        $response = $this->actingAs($this->owner)->getJson($this->url($sprint))->assertOk();

        // The story row of the stories endpoint, and the request row of the requests endpoint.
        $storyRow = $this->getJson("/api/projects/{$this->project->slug}/stories/{$story->slug}")->json();
        $this->assertSame([$storyRow['data']], $response->json('stories'));
        $this->assertSame($storyRow['requests'], $response->json('requests'));
    }

    public function test_approving_answers_the_stories_it_moved_and_their_requests(): void
    {
        $sprint = $this->sprintWith(SprintStatus::PROPOSED, ['01-a' => UserStoryStatus::SHAPING]);

        $this->actingAs($this->owner)->patchJson($this->url($sprint, 'approve'))
            ->assertOk()
            ->assertJsonPath('data.status', SprintStatus::IN_PROGRESS)
            ->assertJsonPath('stories.0.status', UserStoryStatus::IN_SPRINT)
            ->assertJsonPath('stories.0.sprint.slug', $sprint->slug)
            ->assertJsonCount(1, 'requests')
            ->assertJsonPath('requests.0.user_story.status', UserStoryStatus::IN_SPRINT);
    }

    public function test_cancelling_answers_the_stories_it_sent_back(): void
    {
        $sprint = $this->sprintWith(SprintStatus::IN_PROGRESS, ['01-a' => UserStoryStatus::IN_SPRINT]);

        $this->actingAs($this->owner)->patchJson($this->url($sprint, 'cancel'))
            ->assertOk()
            ->assertJsonPath('data.status', SprintStatus::CANCELLED)
            ->assertJsonPath('stories.0.status', UserStoryStatus::BACKLOG)
            ->assertJsonPath('requests.0.user_story.status', UserStoryStatus::BACKLOG);
    }

    public function test_closing_answers_the_stories_it_returned(): void
    {
        $sprint = $this->sprintWith(SprintStatus::REVIEW, ['01-a' => UserStoryStatus::DONE, '02-b' => UserStoryStatus::IN_SPRINT]);

        $this->actingAs($this->owner)->patchJson($this->url($sprint, 'close'))
            ->assertOk()
            ->assertJsonPath('data.stories.0.outcome', Sprint::OUTCOME_ACCEPTED)
            ->assertJsonPath('data.stories.1.outcome', Sprint::OUTCOME_RETURNED)
            ->assertJsonPath('stories.1.status', UserStoryStatus::BACKLOG)
            ->assertJsonCount(2, 'requests');
    }

    public function test_changing_a_running_sprints_stories_answers_the_removed_ones_too(): void
    {
        $sprint = $this->sprintWith(SprintStatus::IN_PROGRESS, ['01-kept' => UserStoryStatus::IN_SPRINT, '02-gone' => UserStoryStatus::IN_SPRINT]);

        $response = $this->actingAs($this->owner)->patchJson($this->url($sprint), ['stories' => ['01-kept']])->assertOk();

        $this->assertCount(1, $response->json('data.stories'));
        $this->assertSame(['01-kept', '02-gone'], array_column($response->json('stories'), 'slug'));
        $this->assertSame(UserStoryStatus::BACKLOG->value, $response->json('stories.1.status'));
        $this->assertCount(2, $response->json('requests'));
    }

    public function test_creating_answers_the_row_and_its_stories(): void
    {
        UserStory::factory()->for($this->project)->create(['slug' => '01-a']);

        $this->actingAs($this->owner)->postJson("/api/projects/{$this->project->slug}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06',
            'stories' => ['01-a'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', SprintStatus::PROPOSED)
            ->assertJsonPath('data.can.approve', true)
            ->assertJsonCount(1, 'data.stories')
            ->assertJsonPath('stories.0.slug', '01-a')
            ->assertJsonPath('requests', []);
    }
}
