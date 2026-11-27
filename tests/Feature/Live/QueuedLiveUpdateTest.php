<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Jobs\SendProjectChanged;
use App\Models\Project;
use App\Models\User;
use App\Models\Roadmap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A save answers without waiting for its live update: what changed is taken at
 * once, and working out who may see it and pushing it runs on the queue
 * (SendProjectChanged). Still one notification per save, listing every item.
 */
class QueuedLiveUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    public function test_a_save_queues_its_live_update_instead_of_sending_it(): void
    {
        Queue::fake();
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->owner)
            ->withHeader('X-Socket-ID', '123.456')
            ->patchJson(route('api.projects.update', $this->project), ['name' => 'Renamed'])
            ->assertOk();

        Event::assertNotDispatched(ProjectChanged::class);
        Queue::assertPushed(SendProjectChanged::class, 1);
        Queue::assertPushed(SendProjectChanged::class, fn (SendProjectChanged $job) => $job->project->is($this->project)
            && array_column($job->changes, 'key') === ["project:{$this->project->id}"]
            && $job->socket === '123.456');
    }

    public function test_the_queued_update_sends_one_notification_listing_every_item_also_a_deleted_one(): void
    {
        $roadmap = Roadmap::factory()->for($this->project)->create();
        Queue::fake();

        $this->actingAs($this->owner)
            ->withHeader('X-Socket-ID', '123.456')
            ->deleteJson(route('api.projects.roadmaps.destroy', [$this->project, $roadmap]))
            ->assertSuccessful();

        $job = Queue::pushed(SendProjectChanged::class)->first();
        $this->assertNotNull($job);
        Event::fake([ProjectChanged::class]);

        // As a worker runs it: from the queue's serialised copy.
        unserialize(serialize($job))->handle();

        Event::assertDispatchedTimes(ProjectChanged::class, 1);
        $event = Event::dispatched(ProjectChanged::class)->first()[0];
        $this->assertSame('123.456', $event->socket);
        $this->assertSame([['type' => 'roadmap', 'id' => $roadmap->id, 'deleted' => true]], array_map(
            fn (array $change) => ['type' => $change['type'], 'id' => $change['id'], 'deleted' => $change['deleted']],
            $event->broadcastWith()['changes'],
        ));
    }
}
