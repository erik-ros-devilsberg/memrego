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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Live updates: every change to a sprint, story, work package or request is
// pushed to the private channel of each user the API would show it to, and to
// no one else. The payload says what changed; the SPA reloads it from the API.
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

    public function test_a_sprint_change_reaches_those_who_see_sprints(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $sprint->update(['status' => 'in_progress']);

        $event = $this->lastEvent();
        $this->assertSame($this->ids($this->owner, $this->developer, $this->admin), $this->recipients($event));
        $this->assertSame('project.changed', $event->broadcastAs());
        $this->assertSame([
            'project' => $this->project->slug,
            'kind' => 'sprint',
            'action' => 'updated',
            'id' => $sprint->id,
            'slug' => $sprint->slug,
            'title' => $sprint->name,
            'status' => 'in_progress',
            'status_changed' => true,
            'sprint' => $sprint->slug,
            'story' => null,
            'updated_at' => $sprint->updated_at->toJSON(),
        ], $event->broadcastWith());
    }

    public function test_a_work_package_change_reaches_those_who_see_sprints_and_names_its_sprint_and_story(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id]);
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'user_story_id' => $story->id]);

        $event = $this->lastEvent();
        $this->assertSame($this->ids($this->owner, $this->developer, $this->admin), $this->recipients($event));
        $payload = $event->broadcastWith();
        $this->assertSame('work_package', $payload['kind']);
        $this->assertSame('created', $payload['action']);
        $this->assertSame($workPackage->id, $payload['id']);
        $this->assertSame($workPackage->text, $payload['title']);
        $this->assertSame($sprint->slug, $payload['sprint']);
        $this->assertSame($story->slug, $payload['story']);
    }

    public function test_a_story_change_reaches_every_member(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $story->update(['title' => 'A better title']);

        $event = $this->lastEvent();
        $this->assertSame(
            $this->ids($this->owner, $this->developer, $this->stakeholder, $this->otherStakeholder, $this->admin),
            $this->recipients($event),
        );
        $this->assertSame('story', $event->broadcastWith()['kind']);
        $this->assertSame('A better title', $event->broadcastWith()['title']);
        $this->assertFalse($event->broadcastWith()['status_changed']);
    }

    public function test_a_request_reaches_every_member_and_admins_but_no_outsider(): void
    {
        Event::fake([ProjectChanged::class]);

        Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);

        $event = $this->lastEvent();
        $this->assertSame(
            $this->ids($this->owner, $this->developer, $this->stakeholder, $this->otherStakeholder, $this->admin),
            $this->recipients($event),
        );
        $this->assertSame('request', $event->broadcastWith()['kind']);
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

        $added = $this->lastEvent()->broadcastWith();
        $this->assertSame(['request', 'updated', $request->id], [$added['kind'], $added['action'], $added['id']]);

        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();
        $this->actingAs($this->stakeholder)
            ->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $request, $request->images()->firstOrFail()]))
            ->assertOk();

        $removed = $this->lastEvent()->broadcastWith();
        $this->assertSame(['request', 'updated', $request->id], [$removed['kind'], $removed['action'], $removed['id']]);
    }

    public function test_an_agent_adding_or_removing_an_image_tells_its_request(): void
    {
        Storage::fake('local');
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        $token = $this->owner->createToken('agent', ["project:{$this->project->slug}"])->plainTextToken;
        $agent = $this->withHeader('Authorization', "Bearer {$token}");
        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();

        $agent->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)],
            ['Accept' => 'application/json'],
        )->assertCreated();
        $this->assertSame($request->id, $this->lastEvent()->broadcastWith()['id']);

        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();
        $agent->deleteJson(route('api.agent.projects.submissions.images.destroy', [$this->project, $request, $request->images()->firstOrFail()]))
            ->assertNoContent();
        $this->assertSame($request->id, $this->lastEvent()->broadcastWith()['id']);
    }

    public function test_deleting_a_request_with_images_tells_only_its_deletion(): void
    {
        Storage::fake('local');
        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        SubmissionImage::create(['submission_id' => $request->id, 'path' => 'requests/a.webp', 'width' => 1, 'height' => 1, 'size' => 1]);
        Event::fake([ProjectChanged::class]);
        $this->travel(1)->seconds();

        $request->delete();

        $actions = Event::dispatched(ProjectChanged::class)->map(fn ($call) => $call[0]->broadcastWith()['action'])->values()->all();
        $this->assertSame(['deleted'], $actions);
    }

    public function test_a_vote_tells_its_story(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $votes = "/api/projects/{$this->project->slug}/stories/{$story->slug}/vote";

        foreach (['cast' => fn () => $this->putJson($votes, ['direction' => 'up']), 'withdrawn' => fn () => $this->deleteJson($votes)] as $what => $write) {
            Event::fake([ProjectChanged::class]);
            $this->travel(2)->seconds();
            $this->actingAs($this->developer);
            $write()->assertOk();

            $payload = $this->lastEvent()->broadcastWith();
            $this->assertSame(['story', 'updated', $story->id], [$payload['kind'], $payload['action'], $payload['id']], $what);
        }
    }

    public function test_adding_or_removing_a_comment_tells_its_story(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $comments = "/api/projects/{$this->project->slug}/stories/{$story->slug}/comments";

        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();
        $id = $this->actingAs($this->developer)->postJson($comments, ['body' => 'A thought'])->assertCreated()->json('data.id');
        $this->assertSame(['story', $story->id], [$this->lastEvent()->broadcastWith()['kind'], $this->lastEvent()->broadcastWith()['id']]);

        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();
        $this->actingAs($this->developer)->deleteJson("{$comments}/{$id}")->assertOk();
        $this->assertSame(['story', $story->id], [$this->lastEvent()->broadcastWith()['kind'], $this->lastEvent()->broadcastWith()['id']]);
    }

    public function test_a_notification_carries_the_items_updated_at(): void
    {
        Event::fake([ProjectChanged::class]);

        $request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);

        $this->assertSame($request->fresh()->updated_at->toJSON(), $this->lastEvent()->broadcastWith()['updated_at']);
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
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        Event::fake([ProjectChanged::class]);

        $story->delete();

        $event = $this->lastEvent();
        $this->assertSame('deleted', $event->broadcastWith()['action']);
        $this->assertContains($this->stakeholder->id, $this->recipients($event));
    }

    public function test_deleting_requests_in_bulk_tells_each_one(): void
    {
        $requests = Submission::factory()->count(2)->create(['project_id' => $this->project->id, 'user_id' => $this->stakeholder->id]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/submissions/delete", ['ids' => $requests->pluck('id')->all()])
            ->assertNoContent();

        $deleted = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0]->broadcastWith())
            ->where('action', 'deleted')
            ->pluck('id')->sort()->values()->all();
        $this->assertSame($requests->pluck('id')->sort()->values()->all(), $deleted);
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
