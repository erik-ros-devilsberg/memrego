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
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A story is one row, the same on every surface (index, show, writes, votes,
 * comments), so the SPA's store can replace a row with any response. A write
 * also returns the story's requests complete, in the requests endpoint's own
 * shape, so the writer's tab takes the requests that followed the story.
 */
class UserStoryResponseTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function story(array $attributes = []): UserStory
    {
        return UserStory::factory()->for($this->project)->create($attributes + [
            'status' => UserStoryStatus::BACKLOG,
            'created_by' => $this->owner->id,
        ]);
    }

    private function requestFor(UserStory $story, string $status = SubmissionStatus::PROMOTED): Submission
    {
        return Submission::factory()->for($this->project)->create(['user_story_id' => $story->id, 'status' => $status]);
    }

    /** The row the index returns for this story, as the viewer sees it. */
    private function indexRow(UserStory $story, User $as): array
    {
        $rows = collect($this->actingAs($as)->getJson(route('projects.stories.index', [$this->project]))->assertOk()->json('data'));

        return $rows->firstWhere('id', $story->id);
    }

    /** The row the requests endpoint returns for this request. */
    private function requestRow(Submission $request): array
    {
        return $this->actingAs($this->owner)
            ->getJson("/api/projects/{$this->project->slug}/submissions/{$request->id}")
            ->assertOk()
            ->json('data');
    }

    public function test_the_index_row_carries_the_creator_and_the_open_sprint(): void
    {
        $story = $this->story();
        Sprint::factory()->for($this->project)->create(['status' => SprintStatus::DONE, 'slug' => 'old'])->stories()->attach($story);
        Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS, 'slug' => 'now', 'name' => 'Now'])->stories()->attach($story);

        $row = $this->indexRow($story, $this->owner);

        $this->assertSame($this->owner->name, $row['created_by_name']);
        $this->assertSame(['slug' => 'now', 'name' => 'Now', 'status' => SprintStatus::IN_PROGRESS], $row['sprint']);
    }

    public function test_a_stakeholder_sees_no_sprint_on_any_row(): void
    {
        $story = $this->story();
        Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS])->stories()->attach($story);
        $stakeholder = $this->member('stakeholder');

        $this->assertNull($this->indexRow($story, $stakeholder)['sprint']);
        $this->actingAs($stakeholder)->getJson(route('projects.stories.show', [$this->project, $story]))
            ->assertOk()->assertJsonPath('data.sprint', null);
    }

    public function test_show_returns_the_index_row_and_the_requests_complete(): void
    {
        $story = $this->story();
        $request = $this->requestFor($story);

        $response = $this->actingAs($this->owner)->getJson(route('projects.stories.show', [$this->project, $story]))->assertOk();

        $this->assertEquals($this->indexRow($story, $this->owner), $response->json('data'));
        $this->assertArrayNotHasKey('requests', $response->json('data'));
        $this->assertEquals([$this->requestRow($request)], $response->json('requests'));
    }

    public function test_accepting_returns_the_story_with_its_requests_done(): void
    {
        $story = $this->story(['status' => UserStoryStatus::IN_SPRINT]);
        $request = $this->requestFor($story);

        $response = $this->actingAs($this->owner)
            ->patchJson(route('api.projects.stories.accept', [$this->project, $story]))
            ->assertOk();

        $this->assertSame(UserStoryStatus::DONE, $response->json('data.status'));
        $this->assertSame(SubmissionStatus::DONE, $response->json('requests.0.status'));
        $this->assertEquals([$this->requestRow($request)], $response->json('requests'));
    }

    public function test_reopening_returns_the_story_with_its_requests_promoted_again(): void
    {
        $story = $this->story(['status' => UserStoryStatus::DONE]);
        $this->requestFor($story, SubmissionStatus::DONE);

        $this->actingAs($this->owner)
            ->patchJson(route('projects.stories.update', [$this->project, $story]), ['status' => UserStoryStatus::BACKLOG, 'reopen' => true])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::BACKLOG)
            ->assertJsonPath('requests.0.status', SubmissionStatus::PROMOTED);
    }

    public function test_planning_returns_the_row_with_its_new_sprint_and_its_requests(): void
    {
        $story = $this->story();
        $this->requestFor($story);
        Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS, 'slug' => 'now', 'name' => 'Now']);

        $this->actingAs($this->owner)
            ->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => 'now'])
            ->assertOk()
            ->assertJsonPath('data.sprint.slug', 'now')
            ->assertJsonCount(1, 'requests');
    }

    public function test_planning_returns_every_sprint_the_story_left_or_joined(): void
    {
        $story = $this->story(['status' => UserStoryStatus::SHAPING]);
        $left = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::PROPOSED, 'slug' => 'before']);
        $left->stories()->attach($story);
        Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS, 'slug' => 'now']);

        $response = $this->actingAs($this->owner)
            ->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => 'now'])
            ->assertOk();

        $sprints = collect($response->json('sprints'))->keyBy('slug');
        $this->assertSame(['before', 'now'], $sprints->keys()->sort()->values()->all());
        $this->assertSame([], $sprints['before']['stories']);
        $this->assertSame([$story->id], array_column($sprints['now']['stories'], 'id'));
        $this->assertArrayHasKey('can', $sprints['now']);
    }

    public function test_renaming_returns_the_work_packages_that_carry_the_title(): void
    {
        $story = $this->story(['status' => UserStoryStatus::IN_SPRINT]);
        $sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $sprint->stories()->attach($story);
        WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'user_story_id' => $story->id]);

        $this->actingAs($this->owner)
            ->patchJson(route('projects.stories.update', [$this->project, $story]), ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('work_packages.0.story.title', 'Renamed')
            ->assertJsonPath('work_packages.0.can.update', true);

        $this->actingAs($this->owner)
            ->patchJson(route('projects.stories.update', [$this->project, $story]), ['description' => 'More'])
            ->assertOk()
            ->assertJsonMissingPath('work_packages');
    }

    public function test_create_edit_and_archive_return_the_index_row(): void
    {
        $created = $this->actingAs($this->owner)
            ->postJson(route('projects.stories.store', [$this->project]), ['slug' => '1-new', 'title' => 'New'])
            ->assertCreated();
        $story = UserStory::where('slug', '1-new')->firstOrFail();
        $this->assertEquals($this->indexRow($story, $this->owner), $created->json('data'));
        $this->assertSame([], $created->json('requests'));

        $edited = $this->actingAs($this->owner)
            ->patchJson(route('projects.stories.update', [$this->project, $story]), ['title' => 'Better'])
            ->assertOk();
        $this->assertEquals($this->indexRow($story, $this->owner), $edited->json('data'));

        $archived = $this->actingAs($this->owner)
            ->deleteJson(route('projects.stories.destroy', [$this->project, $story]))
            ->assertOk();
        $this->assertSame(UserStoryStatus::ARCHIVED, $archived->json('data.status'));
        $this->assertArrayHasKey('created_by_name', $archived->json('data'));
    }

    public function test_a_vote_returns_the_index_row(): void
    {
        $story = $this->story();

        $response = $this->actingAs($this->owner)
            ->putJson(route('api.projects.stories.vote', [$this->project, $story]), ['direction' => 'up'])
            ->assertOk();

        $this->assertEquals($this->indexRow($story, $this->owner), $response->json('data'));
    }

    public function test_a_new_comment_returns_the_story_with_its_count(): void
    {
        $story = $this->story();

        $response = $this->actingAs($this->owner)
            ->postJson(route('api.projects.stories.comments.store', [$this->project, $story]), ['body' => 'One'])
            ->assertCreated();

        $this->assertSame('One', $response->json('data.body'));
        $this->assertSame(1, $response->json('story.comment_count'));
        $this->assertEquals($this->indexRow($story, $this->owner), $response->json('story'));
    }

    public function test_deleting_a_comment_returns_the_story_with_its_count(): void
    {
        $story = $this->story();
        $comment = $story->comments()->create(['user_id' => $this->owner->id, 'body' => 'One']);

        $this->actingAs($this->owner)
            ->deleteJson(route('api.projects.stories.comments.destroy', [$this->project, $story, $comment]))
            ->assertOk()
            ->assertJsonPath('story.comment_count', 0)
            ->assertJsonPath('story.id', $story->id);
    }
}
