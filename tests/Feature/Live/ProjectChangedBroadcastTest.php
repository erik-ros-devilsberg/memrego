<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Live updates: one API call sends at most one notification to each user who
// may see something it changed, after the call. It lists every changed item
// that user may see (type, id, deleted, updated_at, plus what addresses it) and
// readable messages.
class ProjectChangedBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $developer;

    private User $stakeholder;

    private User $otherStakeholder;

    private User $admin;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner');
        $this->developer = $this->member('developer');
        $this->stakeholder = $this->member('stakeholder');
        $this->otherStakeholder = $this->member('stakeholder');
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->outsider = User::factory()->create(['is_admin' => false]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /** The user ids an event was sent to, from its channel names. */
    private function recipients(ProjectChanged $event): array
    {
        $ids = array_map(fn ($channel) => (int) str_replace('private-user.', '', $channel->name), $event->broadcastOn());
        sort($ids);

        return $ids;
    }

    private function ids(User ...$users): array
    {
        $ids = array_map(fn (User $user) => $user->id, $users);
        sort($ids);

        return $ids;
    }

    private function lastEvent(): ProjectChanged
    {
        $events = Event::dispatched(ProjectChanged::class);
        $this->assertNotEmpty($events, 'No ProjectChanged event was dispatched.');

        return $events->last()[0];
    }

    /** The notification a user received, failing unless it is exactly one. */
    private function notificationFor(User $user): array
    {
        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => in_array($user->id, $this->recipients($event), true))
            ->values();
        $this->assertCount(1, $received, "User {$user->id} should get exactly one notification.");

        return $received[0]->broadcastWith();
    }

    /** Each change as [type, id, deleted]. */
    private function changes(array $payload): array
    {
        return array_map(fn ($change) => [$change['type'], $change['id'], $change['deleted']], $payload['changes']);
    }

    public function test_a_sprint_change_reaches_those_who_see_sprints(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'name' => 'Week 40'])->fresh();
        Event::fake([ProjectChanged::class]);

        $sprint->update(['status' => 'in_progress']);
        ProjectChanged::send($this->project, $sprint);

        $event = $this->lastEvent();
        $this->assertSame($this->ids($this->owner, $this->developer, $this->admin), $this->recipients($event));
        $this->assertSame('project.changed', $event->broadcastAs());
        $this->assertSame([
            'project' => $this->project->slug,
            'messages' => ['Sprint "Week 40" moved to running'],
            'changes' => [[
                'type' => 'sprint',
                'id' => $sprint->id,
                'slug' => $sprint->slug,
                'deleted' => false,
                'updated_at' => $sprint->updated_at->toJSON(),
            ]],
        ], $event->broadcastWith());
    }

    public function test_a_work_package_change_reaches_those_who_see_sprints_and_names_its_sprint_and_story(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id]);
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'user_story_id' => $story->id, 'title' => 'Build it']);
        ProjectChanged::send($this->project, $workPackage);

        $event = $this->lastEvent();
        $this->assertSame($this->ids($this->owner, $this->developer, $this->admin), $this->recipients($event));
        $payload = $event->broadcastWith();
        $this->assertSame(['New work package "Build it"'], $payload['messages']);
        $this->assertSame([
            'type' => 'work_package',
            'id' => $workPackage->id,
            'sprint' => $sprint->slug,
            'story' => $story->slug,
            'deleted' => false,
            'updated_at' => $workPackage->updated_at->toJSON(),
        ], $payload['changes'][0]);
    }

    public function test_a_story_change_reaches_every_member(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id])->fresh();
        Event::fake([ProjectChanged::class]);

        $story->update(['title' => 'A better title']);
        ProjectChanged::send($this->project, $story);

        $event = $this->lastEvent();
        $this->assertSame(
            $this->ids($this->owner, $this->developer, $this->stakeholder, $this->otherStakeholder, $this->admin),
            $this->recipients($event),
        );
        $this->assertSame(['Story "A better title" edited'], $event->broadcastWith()['messages']);
        $this->assertSame([['story', $story->id, false]], $this->changes($event->broadcastWith()));
    }

    public function test_a_line_naming_one_request_carries_its_number(): void
    {
        Event::fake([ProjectChanged::class]);
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'title' => 'Dark mode'])->fresh();
        $request->update(['title' => 'Dark mode, everywhere']);

        ProjectChanged::send($this->project, $request);

        $this->assertSame(["Request #{$request->id} \"Dark mode, everywhere\" edited"], $this->lastEvent()->broadcastWith()['messages']);
    }

    public function test_a_request_reaches_every_member_and_admins_but_no_outsider(): void
    {
        Event::fake([ProjectChanged::class]);

        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id, 'title' => 'Dark mode']);
        ProjectChanged::send($this->project, $request);

        $event = $this->lastEvent();
        $this->assertSame(
            $this->ids($this->owner, $this->developer, $this->stakeholder, $this->otherStakeholder, $this->admin),
            $this->recipients($event),
        );
        $this->assertSame(["New request #{$request->id}: Dark mode"], $event->broadcastWith()['messages']);
        $this->assertSame([['request', $request->id, false]], $this->changes($event->broadcastWith()));
    }

    public function test_adding_or_removing_an_image_tells_its_request(): void
    {
        Storage::fake('local');
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds(); // updated_at has second precision

        $this->actingAs($this->stakeholder)->post(
            route('api.projects.submissions.images.store', [$this->project, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)],
            ['Accept' => 'application/json'],
        )->assertCreated();

        $this->assertSame([['request', $request->id, false]], $this->changes($this->notificationFor($this->owner)));

        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();
        $this->actingAs($this->stakeholder)
            ->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $request, $request->images()->firstOrFail()]))
            ->assertOk();

        $this->assertSame([['request', $request->id, false]], $this->changes($this->notificationFor($this->owner)));
    }

    public function test_an_agent_adding_or_removing_an_image_tells_its_request(): void
    {
        Storage::fake('local');
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;
        $agent = $this->withHeader('Authorization', "Bearer {$token}");
        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();

        $agent->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)],
            ['Accept' => 'application/json'],
        )->assertCreated();
        $this->assertSame([['request', $request->id, false]], $this->changes($this->notificationFor($this->developer)));

        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();
        $agent->deleteJson(route('api.agent.projects.submissions.images.destroy', [$this->project, $request, $request->images()->firstOrFail()]))
            ->assertNoContent();
        $this->assertSame([['request', $request->id, false]], $this->changes($this->notificationFor($this->developer)));
    }

    public function test_deleting_a_request_with_images_tells_only_its_deletion(): void
    {
        Storage::fake('local');
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        SubmissionImage::create(['submission_id' => $request->id, 'path' => 'requests/a.webp', 'width' => 1, 'height' => 1, 'size' => 1]);
        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();

        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/submissions/delete", ['ids' => [$request->id]])
            ->assertNoContent();

        $this->assertSame([['request', $request->id, true]], $this->changes($this->notificationFor($this->owner)));
    }

    public function test_a_vote_tells_its_request(): void
    {
        $request = Submission::factory()->create(['project_id' => $this->project->id]);
        $votes = "/api/projects/{$this->project->slug}/submissions/{$request->id}/vote";

        foreach (['cast' => fn () => $this->putJson($votes, ['direction' => 'up']), 'withdrawn' => fn () => $this->deleteJson($votes)] as $what => $write) {
            Event::fake([ProjectChanged::class]);
            $this->travel(2)->seconds();
            $this->actingAs($this->developer);
            $write()->assertOk();

            $this->assertSame([['request', $request->id, false]], $this->changes($this->notificationFor($this->owner)), $what);
        }
    }

    public function test_adding_or_removing_a_comment_tells_its_story(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $comments = "/api/projects/{$this->project->slug}/stories/{$story->slug}/comments";

        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();
        $id = $this->actingAs($this->developer)->postJson($comments, ['body' => 'A thought'])->assertCreated()->json('data.id');
        $this->assertSame([['story', $story->id, false]], $this->changes($this->notificationFor($this->owner)));

        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();
        $this->actingAs($this->developer)->deleteJson("{$comments}/{$id}")->assertOk();
        $this->assertSame([['story', $story->id, false]], $this->changes($this->notificationFor($this->owner)));
    }

    public function test_a_notification_carries_the_items_updated_at(): void
    {
        Event::fake([ProjectChanged::class]);

        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        ProjectChanged::send($this->project, $request);

        $this->assertSame($request->fresh()->updated_at->toJSON(), $this->lastEvent()->broadcastWith()['changes'][0]['updated_at']);
    }

    public function test_a_request_change_skips_the_tab_that_made_it(): void
    {
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->stakeholder)
            ->withHeader('X-Socket-ID', '123.456')
            ->patchJson("/api/projects/{$this->project->slug}/submissions/{$request->id}", ['title' => 'Edited'])
            ->assertOk();

        $this->assertSame('123.456', $this->lastEvent()->socket);
    }

    public function test_a_story_change_skips_the_tab_that_made_it(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->withHeader('X-Socket-ID', '123.456')
            ->patchJson("/api/projects/{$this->project->slug}/stories/{$story->slug}", ['title' => 'Edited'])
            ->assertOk();

        $this->assertSame('123.456', $this->lastEvent()->socket);
    }

    public function test_a_deleted_item_still_reaches_those_who_saw_it(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'title' => 'Gone']);
        Event::fake([ProjectChanged::class]);

        $story->delete();
        ProjectChanged::send($this->project, $story);

        $event = $this->lastEvent();
        $this->assertSame([['story', $story->id, true]], $this->changes($event->broadcastWith()));
        $this->assertSame(['Story "Gone" deleted'], $event->broadcastWith()['messages']);
        $this->assertContains($this->stakeholder->id, $this->recipients($event));
    }

    public function test_deleting_requests_in_bulk_sends_one_notification_listing_every_one(): void
    {
        $requests = Submission::factory()->count(2)->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/submissions/delete", ['ids' => $requests->pluck('id')->all()])
            ->assertNoContent();

        $payload = $this->notificationFor($this->developer);
        $this->assertEqualsCanonicalizing(
            $requests->map(fn ($r) => ['request', $r->id, true])->all(),
            $this->changes($payload),
        );
        $this->assertSame(['2 requests deleted'], $payload['messages']);
    }

    public function test_accepting_a_story_sends_one_notification_with_the_requests_that_followed(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => 'in_sprint', 'title' => 'Login']);
        $requests = Submission::factory()->count(2)->create(['project_id' => $this->project->id, 'user_story_id' => $story->id, 'status' => 'promoted']);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.stories.accept', [$this->project, $story]))
            ->assertOk();

        $payload = $this->notificationFor($this->stakeholder);
        $this->assertSame(
            [['story', $story->id, false], ['request', $requests[0]->id, false], ['request', $requests[1]->id, false]],
            $this->changes($payload),
        );
        $this->assertSame(['Story "Login" moved to done', '2 requests moved to done'], $payload['messages']);
    }

    public function test_a_user_who_may_see_nothing_that_changed_gets_no_notification(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => 'proposed']);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['name' => 'Renamed'])
            ->assertOk();

        $this->notificationFor($this->developer);
        $everyone = Event::dispatched(ProjectChanged::class)->flatMap(fn ($call) => $this->recipients($call[0]))->all();
        $this->assertNotContains($this->stakeholder->id, $everyone);
    }

    public function test_a_failed_write_sends_nothing(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => 'backlog']);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.stories.accept', [$this->project, $story]))
            ->assertUnprocessable();

        Event::assertNotDispatched(ProjectChanged::class);
    }

    public function test_every_write_sends_each_user_at_most_one_notification(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => 'in_sprint']);
        Submission::factory()->count(2)->create(['project_id' => $this->project->id, 'user_story_id' => $story->id, 'status' => 'promoted']);
        $open = Submission::factory()->create(['project_id' => $this->project->id, 'status' => 'new']);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => 'proposed']);
        $other = UserStory::factory()->create(['project_id' => $this->project->id, 'status' => 'backlog']);
        $base = "/api/projects/{$this->project->slug}";

        $writes = [
            'accept' => fn () => $this->patchJson("{$base}/stories/{$story->slug}/accept"),
            'reopen story' => fn () => $this->patchJson("{$base}/stories/{$story->slug}", ['status' => 'backlog', 'reopen' => true]),
            'plan story' => fn () => $this->putJson("{$base}/stories/{$other->slug}/sprint", ['sprint' => $sprint->slug]),
            'attach request' => fn () => $this->putJson("{$base}/submissions/{$open->id}/story", ['user_story_id' => $other->id]),
            'vote' => fn () => $this->putJson("{$base}/submissions/{$open->id}/vote", ['direction' => 'up']),
            'comment' => fn () => $this->postJson("{$base}/stories/{$other->slug}/comments", ['body' => 'Hi']),
            'sprint stories' => fn () => $this->patchJson("{$base}/sprints/{$sprint->slug}", ['stories' => [$other->slug, $story->slug]]),
            'approve' => fn () => $this->patchJson("{$base}/sprints/{$sprint->slug}/approve"),
            'cancel' => fn () => $this->patchJson("{$base}/sprints/{$sprint->slug}/cancel", ['stories' => [$other->slug => 'backlog', $story->slug => 'archive']]),
        ];

        foreach ($writes as $what => $write) {
            Event::fake([ProjectChanged::class]);
            $this->travel(2)->seconds();
            $this->actingAs($this->owner);
            $this->assertTrue($write()->isSuccessful(), $what);

            $perUser = Event::dispatched(ProjectChanged::class)
                ->flatMap(fn ($call) => $this->recipients($call[0]))
                ->countBy()
                ->filter(fn ($n) => $n > 1);
            $this->assertSame([], $perUser->all(), "{$what} sent a user more than one notification");
        }
    }

    public function test_a_write_succeeds_when_the_push_server_is_down(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/stories/{$story->slug}", ['title' => 'Still saved'])
            ->assertOk();

        $this->assertSame('Still saved', $story->fresh()->title);
    }
}
