<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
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
