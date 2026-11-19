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

class UserStoryPageTest extends TestCase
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
        return UserStory::factory()->for($this->project)->create($attributes + ['status' => UserStoryStatus::BACKLOG]);
    }

    private function sprint(SprintStatus $status, array $attributes = []): Sprint
    {
        return Sprint::factory()->for($this->project)->create(['status' => $status] + $attributes);
    }

    private function show(UserStory $story, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->getJson(route('projects.stories.show', [$this->project, $story]));
    }

    private function putSprint(UserStory $story, ?string $sprint, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)
            ->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => $sprint]);
    }

    public function test_show_carries_the_creator_name(): void
    {
        $story = $this->story(['created_by' => $this->owner->id]);

        $this->show($story)->assertOk()->assertJsonPath('data.created_by_name', $this->owner->name);
    }

    public function test_show_carries_the_open_sprint_over_a_closed_one(): void
    {
        $story = $this->story();
        $this->sprint(SprintStatus::DONE, ['slug' => 'old'])->stories()->attach($story);
        $this->sprint(SprintStatus::IN_PROGRESS, ['slug' => 'now', 'name' => 'Now'])->stories()->attach($story);

        $this->show($story)
            ->assertOk()
            ->assertJsonPath('data.sprint', ['slug' => 'now', 'name' => 'Now', 'status' => SprintStatus::IN_PROGRESS->value]);
    }

    public function test_show_has_no_sprint_when_not_planned(): void
    {
        $this->show($this->story())->assertOk()->assertJsonPath('data.sprint', null);
    }

    public function test_show_lists_every_linked_request_to_every_member(): void
    {
        $story = $this->story();
        $developer = $this->member('developer');
        Submission::factory()->for($this->project)->create(['user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED, 'title' => 'Mine', 'user_id' => $developer->id]);
        Submission::factory()->for($this->project)->create(['user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED, 'title' => 'Theirs']);

        $this->show($story)->assertOk()->assertJsonCount(2, 'requests');

        $this->show($story, $developer)
            ->assertOk()
            ->assertJsonCount(2, 'requests')
            ->assertJsonStructure(['requests' => [['id', 'title', 'type', 'status', 'body', 'filed_by', 'images', 'can']]]);

        $this->show($story, $this->member('stakeholder'))->assertOk()->assertJsonCount(2, 'requests');
    }

    public function test_adding_to_a_proposed_sprint_links_it_and_shapes_the_story(): void
    {
        $story = $this->story();
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        $this->putSprint($story, $sprint->slug)
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::SHAPING)
            ->assertJsonPath('data.sprint.slug', $sprint->slug);

        $this->assertTrue($sprint->stories()->whereKey($story->id)->exists());
    }

    public function test_adding_to_a_running_sprint_puts_the_story_in_the_sprint(): void
    {
        $story = $this->story();
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->putSprint($story, $sprint->slug)
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::IN_SPRINT);
    }

    public function test_moving_leaves_the_other_open_sprint_but_keeps_closed_history(): void
    {
        $story = $this->story(['status' => UserStoryStatus::SHAPING]);
        $from = $this->sprint(SprintStatus::PROPOSED);
        $closed = $this->sprint(SprintStatus::DONE);
        $from->stories()->attach($story);
        $closed->stories()->attach($story);
        $to = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->putSprint($story, $to->slug)->assertOk();

        $this->assertFalse($from->stories()->whereKey($story->id)->exists());
        $this->assertTrue($closed->stories()->whereKey($story->id)->exists());
        $this->assertTrue($to->stories()->whereKey($story->id)->exists());
    }

    public function test_back_to_the_backlog_leaves_open_sprints(): void
    {
        $story = $this->story(['status' => UserStoryStatus::IN_SPRINT]);
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);
        $sprint->stories()->attach($story);

        $this->putSprint($story, null)
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::BACKLOG)
            ->assertJsonPath('data.sprint', null);

        $this->assertFalse($sprint->stories()->whereKey($story->id)->exists());
    }

    public function test_a_closed_or_unknown_sprint_is_refused(): void
    {
        $story = $this->story();
        $done = $this->sprint(SprintStatus::DONE);
        $elsewhere = Sprint::factory()->create(['status' => SprintStatus::PROPOSED]);

        $this->putSprint($story, $done->slug)->assertUnprocessable()->assertJsonValidationErrors('sprint');
        $this->putSprint($story, $elsewhere->slug)->assertUnprocessable()->assertJsonValidationErrors('sprint');
        $this->putSprint($story, 'nope')->assertUnprocessable()->assertJsonValidationErrors('sprint');
    }

    public function test_a_done_story_cannot_be_planned(): void
    {
        $story = $this->story(['status' => UserStoryStatus::DONE]);
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        $this->putSprint($story, $sprint->slug)->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_only_the_product_owner_plans_a_story(): void
    {
        $story = $this->story();
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        $this->putSprint($story, $sprint->slug, $this->member('developer'))->assertForbidden();
        $this->putSprint($story, $sprint->slug, $this->member('stakeholder'))->assertForbidden();
    }

    public function test_unauthenticated_is_401(): void
    {
        $story = $this->story();

        $this->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => null])->assertUnauthorized();
    }

    public function test_show_says_whether_the_viewer_may_accept_the_story(): void
    {
        $story = $this->story();

        $this->show($story)->assertOk()->assertJsonPath('data.can.accept', true);
        $this->show($story, $this->member('developer'))->assertOk()->assertJsonPath('data.can.accept', false);
    }
}
