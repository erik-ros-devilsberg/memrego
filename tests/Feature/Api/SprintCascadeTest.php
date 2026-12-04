<?php

namespace Tests\Feature\Api;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A sprint moves its stories, their requests follow, and the one notification
 * of the call lists the sprint first, then every story it moved and every
 * request that followed.
 */
class SprintCascadeTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $developer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner');
        $this->developer = $this->member('developer');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function sprintWith(SprintStatus $status, UserStoryStatus $storyStatus): array
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => $status]);
        $story = UserStory::factory()->for($this->project)->create(['status' => $storyStatus]);
        $sprint->stories()->save($story);
        $request = Submission::factory()->for($this->project)->create([
            'user_story_id' => $story->id,
            'status' => $storyStatus === UserStoryStatus::DONE ? SubmissionStatus::DONE : SubmissionStatus::PROMOTED,
        ]);

        return [$sprint, $story, $request];
    }

    /** The developer's one notification, as [type, id] pairs. */
    private function told(): array
    {
        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$this->developer->id}"))
            ->values();
        $this->assertCount(1, $received);

        return array_map(fn ($c) => [$c['type'], $c['id']], $received[0]->broadcastWith()['changes']);
    }

    public function test_approving_moves_the_stories_into_the_sprint_and_tells_it_in_one_notification(): void
    {
        [$sprint, $story, $request] = $this->sprintWith(SprintStatus::PROPOSED, UserStoryStatus::SHAPING);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/approve")->assertOk();

        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->told());
        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
    }

    public function test_cancelling_sends_the_stories_back_and_tells_it_in_one_notification(): void
    {
        [$sprint, $story] = $this->sprintWith(SprintStatus::IN_PROGRESS, UserStoryStatus::IN_SPRINT);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/cancel", ['stories' => [$story->slug => 'backlog']])->assertOk();

        $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->told());
    }

    public function test_cancelling_reopens_the_requests_of_a_done_story_it_sends_back(): void
    {
        [$sprint, $story, $request] = $this->sprintWith(SprintStatus::IN_PROGRESS, UserStoryStatus::DONE);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/cancel", ['stories' => [$story->slug => 'backlog']])->assertOk();

        $this->assertSame(SubmissionStatus::PROMOTED, $request->fresh()->status);
        $this->assertSame([['sprint', $sprint->id], ['story', $story->id], ['request', $request->id]], $this->told());
    }

    public function test_changing_a_running_sprints_stories_tells_every_story_it_added_or_removed(): void
    {
        [$sprint, $kept] = $this->sprintWith(SprintStatus::IN_PROGRESS, UserStoryStatus::IN_SPRINT);
        $added = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => [$added->slug]])
            ->assertOk();

        $this->assertSame(UserStoryStatus::IN_SPRINT, $added->fresh()->status);
        $this->assertSame(UserStoryStatus::BACKLOG, $kept->fresh()->status);
        $told = $this->told();
        $this->assertSame(['sprint', $sprint->id], $told[0]);
        $this->assertEqualsCanonicalizing([['story', $added->id], ['story', $kept->id]], array_slice($told, 1));
    }

    // A proposed sprint moves no status, but a story's sprint is part of its row.
    public function test_changing_a_proposed_sprints_stories_moves_the_stories_version(): void
    {
        [$sprint, $removed] = $this->sprintWith(SprintStatus::PROPOSED, UserStoryStatus::BACKLOG);
        $added = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        $before = [$added->updated_at, $removed->updated_at];
        $this->travel(2)->seconds();
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => [$added->slug]])
            ->assertOk();

        $this->assertTrue($added->fresh()->updated_at->gt($before[0]));
        $this->assertTrue($removed->fresh()->updated_at->gt($before[1]));
        $this->assertEqualsCanonicalizing([['story', $added->id], ['story', $removed->id]], array_slice($this->told(), 1));
    }

    public function test_planning_a_sprint_with_stories_tells_them(): void
    {
        $story = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/sprints", ['slug' => 'next', 'name' => 'Next', 'goal' => 'Ship', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'stories' => [$story->slug]])
            ->assertCreated();

        $this->assertSame(['story', $story->id], $this->told()[1]);
    }

    public function test_stories_moved_by_a_story_list_change_are_saved_through_the_model(): void
    {
        [$sprint, $kept] = $this->sprintWith(SprintStatus::IN_PROGRESS, UserStoryStatus::IN_SPRINT);
        $added = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        $saved = [];
        UserStory::updated(function (UserStory $story) use (&$saved) {
            $saved[] = $story->id;
        });

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => [$added->slug]])
            ->assertOk();

        $this->assertEqualsCanonicalizing([$added->id, $kept->id], $saved);
    }

    public function test_closing_tells_the_sprint_first_then_the_stories_it_returned(): void
    {
        [$sprint, $story] = $this->sprintWith(SprintStatus::REVIEW, UserStoryStatus::IN_SPRINT);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/close")->assertOk();

        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->told());
    }
}
