<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// What every write endpoint tells, as the admin (who sees everything) receives
// it: the changed items as [type, id], in order, the root first. An endpoint
// that tells nothing lists [].
class EveryWriteTellsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $developer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner');
        $this->developer = $this->member('developer');
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /** Run one write and return what the admin was told, failing unless it succeeded. */
    private function tells(callable $write): array
    {
        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();

        $response = $write();
        $this->assertInstanceOf(TestResponse::class, $response);
        $this->assertTrue($response->isSuccessful(), $response->getContent());

        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$this->admin->id}"))
            ->values();
        $this->assertLessThanOrEqual(1, $received->count(), 'More than one notification.');

        return $received->isEmpty()
            ? []
            : array_map(fn ($c) => [$c['type'], $c['id']], $received[0]->broadcastWith()['changes']);
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner);
    }

    private function asAgent(): static
    {
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function story(UserStoryStatus $status = UserStoryStatus::BACKLOG): UserStory
    {
        return UserStory::factory()->for($this->project)->create(['status' => $status]);
    }

    private function request(?UserStory $story = null, string $status = 'new'): Submission
    {
        return Submission::factory()->for($this->project)->create([
            'user_id' => $this->developer->id,
            'user_story_id' => $story?->id,
            'status' => $story === null ? $status : ($story->status === UserStoryStatus::DONE ? 'done' : 'promoted'),
        ]);
    }

    private function sprint(SprintStatus $status, UserStory ...$stories): Sprint
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => $status]);
        $sprint->stories()->saveMany($stories);

        return $sprint;
    }

    private function workPackage(Sprint $sprint, array $attributes = []): WorkPackage
    {
        return WorkPackage::factory()->for($sprint)->create($attributes);
    }

    // Sprints, human surface

    public function test_proposing_a_sprint_tells_the_sprint_then_its_stories(): void
    {
        $story = $this->story();

        $told = $this->tells(fn () => $this->asOwner()->postJson("/api/projects/{$this->project->slug}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'goal' => 'g', 'stories' => [$story->slug],
        ]));

        $this->assertSame([['sprint', Sprint::where('slug', 'next')->value('id')], ['story', $story->id]], $told);
    }

    public function test_editing_a_sprint_tells_the_sprint(): void
    {
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['name' => 'Renamed']),
        ));
    }

    public function test_changing_a_running_sprints_stories_tells_the_sprint_then_the_story_it_added(): void
    {
        $kept = $this->story(UserStoryStatus::IN_SPRINT);
        $added = $this->story();
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS, $kept);

        $this->assertSame([['sprint', $sprint->id], ['story', $added->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => [$kept->slug, $added->slug]]),
        ));
    }

    public function test_deleting_a_sprint_sends_its_open_stories_back_and_tells_them_and_its_work_packages(): void
    {
        $open = $this->story(UserStoryStatus::IN_SPRINT);
        $done = $this->story(UserStoryStatus::DONE);
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS, $open, $done);
        $workPackage = $this->workPackage($sprint);

        $this->assertSame([['sprint', $sprint->id], ['story', $open->id], ['work_package', $workPackage->id]], $this->tells(
            fn () => $this->asAgent()->deleteJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$sprint->slug}"),
        ));
        $this->assertSame(UserStoryStatus::BACKLOG, $open->fresh()->status);
        $this->assertSame(UserStoryStatus::DONE, $done->fresh()->status);
        $this->assertModelMissing($workPackage);
    }

    public function test_approving_tells_the_sprint_then_its_stories(): void
    {
        $story = $this->story(UserStoryStatus::SHAPING);
        $this->request($story);
        $sprint = $this->sprint(SprintStatus::PROPOSED, $story);

        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/approve"),
        ));
    }

    public function test_taking_back_an_approval_tells_the_sprint_then_its_stories(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);
        $this->request($story);
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS, $story);

        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/unapprove"),
        ));
    }

    public function test_cancelling_tells_the_sprint_its_stories_and_the_requests_that_followed(): void
    {
        // Cancelling tells the stories by slug, so the slugs fix their order.
        $open = $this->story(UserStoryStatus::IN_SPRINT);
        $open->update(['slug' => '01-open']);
        $done = $this->story(UserStoryStatus::DONE);
        $done->update(['slug' => '02-done']);
        $request = $this->request($done);
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS, $open, $done);

        $this->assertSame([['sprint', $sprint->id], ['story', $open->id], ['story', $done->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/cancel", ['stories' => [$open->slug => 'backlog', $done->slug => 'archive']]),
        ));
    }

    public function test_cancelling_an_empty_sprint_through_an_edit_tells_the_sprint(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['status' => 'cancelled']),
        ));
    }

    public function test_closing_tells_the_sprint_then_the_stories_it_returned(): void
    {
        $accepted = $this->story(UserStoryStatus::DONE);
        $returned = $this->story(UserStoryStatus::IN_SPRINT);
        $sprint = $this->sprint(SprintStatus::REVIEW, $accepted, $returned);

        $this->assertSame([['sprint', $sprint->id], ['story', $returned->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/close"),
        ));
    }

    // Sprints, agent surface

    public function test_an_agent_proposing_editing_and_deleting_a_sprint_tells_the_sprint(): void
    {
        $told = $this->tells(fn () => $this->asAgent()->postJson("/api/agent/v1/projects/{$this->project->slug}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'goal' => 'g',
        ]));
        $sprint = Sprint::where('slug', 'next')->firstOrFail();
        $this->assertSame([['sprint', $sprint->id]], $told);

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/next", ['name' => 'Renamed']),
        ));
        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asAgent()->deleteJson("/api/agent/v1/projects/{$this->project->slug}/sprints/next"),
        ));
    }

    // Stories, human surface

    public function test_creating_and_editing_a_story_tells_the_story(): void
    {
        $told = $this->tells(fn () => $this->asOwner()->postJson(route('projects.stories.store', $this->project), ['slug' => '01-new', 'title' => 'New']));
        $story = UserStory::where('slug', '01-new')->firstOrFail();
        $this->assertSame([['story', $story->id]], $told);

        $this->assertSame([['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['title' => 'Edited']),
        ));
    }

    public function test_moving_a_story_tells_the_story_then_the_requests_that_followed(): void
    {
        $story = $this->story(UserStoryStatus::DONE);
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['status' => 'backlog', 'reopen' => true]),
        ));
    }

    public function test_accepting_a_story_tells_the_story_then_its_requests(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('api.projects.stories.accept', [$this->project, $story])),
        ));
    }

    public function test_planning_a_story_tells_the_story_and_every_sprint_it_left_or_joined(): void
    {
        $story = $this->story(UserStoryStatus::SHAPING);
        $left = $this->sprint(SprintStatus::PROPOSED, $story);
        $joined = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->assertSame([['story', $story->id], ['sprint', $left->id], ['sprint', $joined->id]], $this->tells(
            fn () => $this->asOwner()->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => $joined->slug, 'move' => true]),
        ));
        $this->assertSame([['story', $story->id], ['sprint', $joined->id]], $this->tells(
            fn () => $this->asOwner()->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => null]),
        ));
    }

    public function test_moving_a_story_between_sprints_tells_the_sprint_it_left(): void
    {
        $story = $this->story(UserStoryStatus::SHAPING);
        $left = $this->sprint(SprintStatus::PROPOSED, $story);
        $joined = $this->sprint(SprintStatus::PROPOSED);

        $this->assertSame([['sprint', $joined->id], ['story', $story->id], ['sprint', $left->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$joined->slug}", ['stories' => [$story->slug], 'move' => true]),
        ));
    }

    public function test_a_story_back_in_the_backlog_tells_the_sprint_it_left(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);
        $left = $this->sprint(SprintStatus::IN_PROGRESS, $story);

        $this->assertSame([['story', $story->id], ['sprint', $left->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['status' => 'backlog']),
        ));
    }

    // A work package row carries its story's title.
    public function test_renaming_a_story_tells_its_work_packages_on_both_surfaces(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);
        $workPackage = $this->workPackage($this->sprint(SprintStatus::IN_PROGRESS, $story), ['user_story_id' => $story->id]);

        $this->assertSame([['story', $story->id], ['work_package', $workPackage->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['title' => 'Renamed']),
        ));
        $this->assertSame([['story', $story->id], ['work_package', $workPackage->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}", ['title' => 'Again']),
        ));
        $this->assertSame([['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['description' => 'More']),
        ));
    }

    public function test_archiving_a_done_story_tells_the_story_then_its_requests(): void
    {
        $story = $this->story(UserStoryStatus::DONE);
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('projects.stories.destroy', [$this->project, $story])),
        ));
    }

    public function test_votes_tell_their_request(): void
    {
        $submission = $this->request();
        $vote = route('api.projects.submissions.vote', [$this->project, $submission]);

        $this->assertSame([['request', $submission->id]], $this->tells(fn () => $this->asOwner()->putJson($vote, ['direction' => 'up'])));
        $this->assertSame([['request', $submission->id]], $this->tells(fn () => $this->asOwner()->deleteJson($vote)));
    }

    public function test_comments_tell_their_request(): void
    {
        $submission = $this->request();
        $comments = route('api.projects.submissions.comments.store', [$this->project, $submission]);

        $told = $this->tells(fn () => $this->asOwner()->postJson($comments, ['body' => 'Hi']));
        $this->assertSame([['request', $submission->id]], $told);
        $comment = $submission->comments()->first();
        $one = route('api.projects.submissions.comments.update', [$this->project, $submission, $comment]);
        $this->assertSame([['request', $submission->id]], $this->tells(fn () => $this->asOwner()->patchJson($one, ['body' => 'Edited'])));
        $this->assertSame([['request', $submission->id]], $this->tells(fn () => $this->asOwner()->deleteJson($one)));
    }

    public function test_comments_tell_their_story(): void
    {
        $story = $this->story();
        $comments = route('api.projects.stories.comments.store', [$this->project, $story]);
        $id = null;
        $this->assertSame([['story', $story->id]], $this->tells(function () use ($comments, &$id) {
            $response = $this->asOwner()->postJson($comments, ['body' => 'A thought']);
            $id = $response->json('data.id');

            return $response;
        }));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asOwner()->patchJson("{$comments}/{$id}", ['body' => 'Sharper'])));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asOwner()->deleteJson("{$comments}/{$id}")));
    }

    // Stories, agent surface

    public function test_an_agent_creating_moving_and_archiving_a_story_tells_the_story_then_its_requests(): void
    {
        $base = "/api/agent/v1/projects/{$this->project->slug}/stories";
        $told = $this->tells(fn () => $this->asAgent()->postJson($base, ['slug' => '01-new', 'title' => 'New']));
        $story = UserStory::where('slug', '01-new')->firstOrFail();
        $this->assertSame([['story', $story->id]], $told);

        $story->update(['status' => 'done']);
        $request = $this->request($story);
        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("{$base}/01-new", ['status' => 'backlog', 'reopen' => true]),
        ));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/01-new")));
    }

    // Requests, human surface

    public function test_filing_editing_and_triaging_a_request_tells_the_request(): void
    {
        $base = "/api/projects/{$this->project->slug}/submissions";
        $told = $this->tells(fn () => $this->asOwner()->postJson($base, ['type' => 'bug', 'title' => 'Broken']));
        $request = Submission::where('title', 'Broken')->firstOrFail();
        $this->assertSame([['request', $request->id]], $told);

        $story = $this->story(UserStoryStatus::DONE);
        $calls = [
            'edit' => fn () => $this->asOwner()->patchJson("{$base}/{$request->id}", ['title' => 'Still broken']),
            'attach' => fn () => $this->asOwner()->putJson("{$base}/{$request->id}/story", ['user_story_id' => $story->id]),
            'detach' => fn () => $this->asOwner()->deleteJson("{$base}/{$request->id}/story"),
            'decline' => fn () => $this->asOwner()->postJson("{$base}/{$request->id}/decline", ['reason' => 'No']),
            'reopen' => fn () => $this->asOwner()->postJson("{$base}/{$request->id}/reopen"),
        ];
        foreach ($calls as $what => $call) {
            $this->assertSame([['request', $request->id]], $this->tells($call), $what);
        }
        $this->assertSame('new', $request->fresh()->status);
    }

    public function test_attaching_a_done_story_makes_the_request_done(): void
    {
        $request = $this->request();
        $story = $this->story(UserStoryStatus::DONE);

        $this->tells(fn () => $this->asOwner()->putJson("/api/projects/{$this->project->slug}/submissions/{$request->id}/story", ['user_story_id' => $story->id]));

        $this->assertSame('done', $request->fresh()->status);
    }

    public function test_adding_and_removing_an_image_tells_the_request(): void
    {
        $request = $this->request();

        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asOwner()->post(
            route('api.projects.submissions.images.store', [$this->project, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)],
            ['Accept' => 'application/json'],
        )));
        $image = $request->images()->firstOrFail();
        $this->assertSame([['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $request, $image])),
        ));
    }

    public function test_deleting_requests_tells_each_one(): void
    {
        $first = $this->request();
        $second = $this->request();
        SubmissionImage::create(['submission_id' => $first->id, 'path' => 'requests/a.webp', 'width' => 1, 'height' => 1, 'size' => 1]);

        $this->assertSame([['request', $first->id], ['request', $second->id]], $this->tells(
            fn () => $this->asOwner()->postJson(route('api.projects.submissions.destroy-many', $this->project), ['ids' => [$first->id, $second->id]]),
        ));
    }

    // Requests, agent surface

    public function test_an_agent_filing_triaging_and_deleting_a_request_tells_the_request(): void
    {
        $base = "/api/agent/v1/projects/{$this->project->slug}/submissions";
        $told = $this->tells(fn () => $this->asAgent()->postJson($base, ['type' => 'bug', 'title' => 'Broken']));
        $request = Submission::where('title', 'Broken')->firstOrFail();
        $this->assertSame([['request', $request->id]], $told);

        $story = $this->story();
        $calls = [
            'edit' => fn () => $this->asAgent()->patchJson("{$base}/{$request->id}", ['title' => 'Still broken']),
            'attach' => fn () => $this->asAgent()->putJson("{$base}/{$request->id}/story", ['user_story_id' => $story->id]),
            'detach' => fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}/story"),
            'decline' => fn () => $this->asAgent()->postJson("{$base}/{$request->id}/decline", ['reason' => 'No']),
            'reopen' => fn () => $this->asAgent()->postJson("{$base}/{$request->id}/reopen"),
            'add image' => fn () => $this->asAgent()->post("{$base}/{$request->id}/images", ['image' => UploadedFile::fake()->image('shot.png', 80, 60)], ['Accept' => 'application/json']),
        ];
        foreach ($calls as $what => $call) {
            $this->assertSame([['request', $request->id]], $this->tells($call), $what);
        }
        $image = $request->images()->firstOrFail();
        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}/images/{$image->id}")));
        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}")));
    }

    // Work packages, both surfaces

    public function test_work_package_writes_tell_only_the_work_package(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);
        foreach (['human' => "/api/projects/{$this->project->slug}", 'agent' => "/api/agent/v1/projects/{$this->project->slug}"] as $surface => $base) {
            $as = fn () => $surface === 'human' ? $this->asOwner() : $this->asAgent();
            $wps = "{$base}/sprints/{$sprint->slug}/work-packages";

            $id = null;
            $told = $this->tells(function () use ($as, $wps, &$id) {
                $response = $as()->postJson($wps, ['title' => 'Build it']);
                $id = $response->json('data.id');

                return $response;
            });
            $this->assertSame([['work_package', $id]], $told, "{$surface} create");

            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->putJson("{$wps}/{$id}/assignee", ['user_id' => $this->owner->id])), "{$surface} assign");
            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->patchJson("{$wps}/{$id}", ['status' => 'done'])), "{$surface} update");
            $comment = null;
            $this->assertSame([['work_package', $id]], $this->tells(function () use ($as, $wps, $id, &$comment) {
                $response = $as()->postJson("{$wps}/{$id}/comments", ['body' => 'Note']);
                $comment = $response->json('data.id');

                return $response;
            }), "{$surface} comment");
            if ($surface === 'human') {
                $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->deleteJson("{$wps}/{$id}/comments/{$comment}")), 'human comment delete');
            }
            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->deleteJson("{$wps}/{$id}")), "{$surface} delete");
        }
    }

    // Roadmaps

    public function test_roadmap_writes_tell_the_roadmap(): void
    {
        $roadmaps = route('api.projects.roadmaps.store', $this->project);
        $id = null;
        $told = $this->tells(function () use ($roadmaps, &$id) {
            $response = $this->asOwner()->postJson($roadmaps, ['name' => 'Plan A']);
            $id = $response->json('data.id');

            return $response;
        });
        $this->assertSame([['roadmap', $id]], $told);
        $one = route('api.projects.roadmaps.update', [$this->project, $id]);
        $this->assertSame([['roadmap', $id]], $this->tells(fn () => $this->asOwner()->patchJson($one, ['name' => 'Plan A+'])));
        $this->assertSame([['roadmap', $id]], $this->tells(fn () => $this->asOwner()->deleteJson($one)));
    }

    public function test_choosing_a_roadmap_tells_it_then_the_one_it_unmarked(): void
    {
        $before = Roadmap::factory()->for($this->project)->create(['chosen' => true]);
        $roadmap = Roadmap::factory()->for($this->project)->create();
        $choose = route('api.projects.roadmaps.choose', [$this->project, $roadmap]);

        $this->assertSame([['roadmap', $roadmap->id], ['roadmap', $before->id]], $this->tells(fn () => $this->asOwner()->putJson($choose)));
        $this->assertSame([['roadmap', $roadmap->id]], $this->tells(fn () => $this->asOwner()->deleteJson(route('api.projects.roadmaps.unchoose', [$this->project, $roadmap]))));
    }

    public function test_milestone_writes_tell_the_milestones_they_changed(): void
    {
        $roadmap = Roadmap::factory()->for($this->project)->create();
        $first = Milestone::factory()->for($roadmap)->create(['position' => 1]);
        $id = null;
        $told = $this->tells(function () use ($roadmap, &$id) {
            $response = $this->asOwner()->postJson(route('api.projects.roadmaps.milestones.store', [$this->project, $roadmap]), ['title' => 'Beta']);
            $id = $response->json('data.id');

            return $response;
        });
        $this->assertSame([['milestone', $id]], $told);
        $one = route('api.projects.milestones.update', [$this->project, $id]);
        $this->assertSame([['milestone', $id]], $this->tells(fn () => $this->asOwner()->patchJson($one, ['title' => 'Public beta'])));
        $this->assertSame([['milestone', $id], ['milestone', $first->id]], $this->tells(
            fn () => $this->asOwner()->putJson(route('api.projects.roadmaps.milestones.order', [$this->project, $roadmap]), ['ids' => [$id, $first->id]]),
        ));
        $this->assertSame([['milestone', $id]], $this->tells(fn () => $this->asOwner()->deleteJson($one)));
    }

    public function test_comments_tell_their_roadmap_or_milestone(): void
    {
        $roadmap = Roadmap::factory()->for($this->project)->create();
        $milestone = Milestone::factory()->for($roadmap)->create();
        foreach (['roadmap' => $roadmap, 'milestone' => $milestone] as $type => $owner) {
            $comments = route("api.projects.{$type}s.comments.store", [$this->project, $owner]);
            $id = null;
            $this->assertSame([[$type, $owner->id]], $this->tells(function () use ($comments, &$id) {
                $response = $this->asOwner()->postJson($comments, ['body' => 'A thought']);
                $id = $response->json('data.id');

                return $response;
            }), "{$type} add");
            $this->assertSame([[$type, $owner->id]], $this->tells(fn () => $this->asOwner()->patchJson("{$comments}/{$id}", ['body' => 'Sharper'])), "{$type} edit");
            $this->assertSame([[$type, $owner->id]], $this->tells(fn () => $this->asOwner()->deleteJson("{$comments}/{$id}")), "{$type} delete");
        }
    }

    public function test_roadmap_changes_read_as_lines_in_the_event_log(): void
    {
        $roadmap = Roadmap::factory()->for($this->project)->create(['name' => 'Plan A']);
        Event::fake([ProjectChanged::class]);

        $this->asOwner()->putJson(route('api.projects.roadmaps.choose', [$this->project, $roadmap]))->assertOk();
        $this->asOwner()->postJson(route('api.projects.roadmaps.milestones.store', [$this->project, $roadmap]), ['title' => 'Beta'])->assertCreated();

        $lines = Event::dispatched(ProjectChanged::class)->map(fn ($call) => $call[0]->broadcastWith()['messages'])->unique()->values()->all();
        $this->assertSame([['Roadmap "Plan A" chosen'], ['New milestone "Beta"']], $lines);
    }

    // Members

    public function test_removing_or_demoting_a_member_tells_the_project_then_the_work_packages_it_released(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);
        $first = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'in_progress']);
        $finished = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'done']);

        $this->assertSame([['project', $this->project->id], ['work_package', $first->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('api.projects.members.update', [$this->project, $this->developer]), ['role' => 'stakeholder']),
        ));

        $this->project->users()->updateExistingPivot($this->developer->id, ['role' => 'developer']);
        $second = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'open']);
        $this->assertSame([['project', $this->project->id], ['work_package', $second->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('api.projects.members.destroy', [$this->project, $this->developer])),
        ));
        $this->assertSame($this->developer->id, $finished->fresh()->assignee_id);
    }

    public function test_a_removed_member_is_told_the_project_is_gone_for_them(): void
    {
        Event::fake([ProjectChanged::class]);

        $this->asOwner()->deleteJson(route('api.projects.members.destroy', [$this->project, $this->developer]))->assertNoContent();

        $theirs = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$this->developer->id}"))
            ->values();
        $this->assertCount(1, $theirs);
        $change = $theirs[0]->broadcastWith()['changes'][0];
        $this->assertSame(['project', $this->project->id, true], [$change['type'], $change['id'], $change['deleted']]);
    }

    public function test_adding_a_member_tells_the_project_to_everyone_the_new_member_included(): void
    {
        $this->assertSame([['project', $this->project->id]], $this->tells(
            fn () => $this->asOwner()->postJson(route('api.projects.members.store', $this->project), ['email' => 'new@example.com', 'role' => 'developer']),
        ));
        $newcomer = User::where('email', 'new@example.com')->firstOrFail();
        Event::assertDispatched(ProjectChanged::class, fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$newcomer->id}"));
    }

    // Projects

    public function test_project_writes_tell_the_project(): void
    {
        $project = route('api.projects.update', $this->project);

        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->patchJson($project, ['name' => 'Renamed'])));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->putJson(route('api.projects.definition-of-done', $this->project), ['items' => ['Tests pass']])));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->putJson(route('api.projects.module-tags', $this->project), ['items' => ['api']])));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asAgent()->putJson("/api/agent/v1/projects/{$this->project->slug}/definition-of-done", ['items' => ['Reviewed']])));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->postJson(route('api.projects.repositories.store', $this->project), ['name' => 'api', 'url' => 'git@example.com:a/api.git'])));
        $repository = $this->project->repositories()->firstOrFail();
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->patchJson(route('api.projects.repositories.update', [$this->project, $repository]), ['url' => 'git@example.com:a/web.git'])));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->asOwner()->deleteJson(route('api.projects.repositories.destroy', [$this->project, $repository]))));
        $this->assertSame([['project', $this->project->id]], $this->tells(fn () => $this->actingAs($this->admin)->deleteJson(route('api.projects.destroy', $this->project))));
    }

    public function test_deleting_a_user_tells_their_project_with_the_work_they_held(): void
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $held = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $this->developer->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        $told = $this->tells(fn () => $this->actingAs($this->admin)->deleteJson(route('api.users.destroy', $this->developer)));

        $this->assertSame([['project', $this->project->id], ['work_package', $held->id]], $told);
    }

    public function test_a_project_change_reads_as_a_line_in_the_event_log(): void
    {
        Event::fake([ProjectChanged::class]);

        $this->asOwner()->patchJson(route('api.projects.update', $this->project), ['name' => 'Renamed'])->assertOk();

        Event::assertDispatched(ProjectChanged::class, fn (ProjectChanged $event) => $event->broadcastWith()['messages'] === ['Project "Renamed" edited']
            && $event->broadcastWith()['changes'][0]['slug'] === $this->project->slug);
    }
}
