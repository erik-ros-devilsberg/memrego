<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Jobs\Middleware\DropWhenStale;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Notifications\ProjectInvitation;
use App\Notifications\SprintReadyForReview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * A notification queued more than a day ago is dropped when a worker gets to
 * it, silently: not sent, not logged, not a failed job. Run by a real worker
 * on the database queue, as production does.
 */
class StaleNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'queue.failed.driver' => 'database-uuids']);
        $this->project = Project::factory()->create();
        $this->user = User::factory()->create();
        $this->project->users()->attach($this->user->id, ['role' => 'product-owner']);
    }

    private function queueLiveUpdate(): void
    {
        ProjectChanged::send($this->project, $this->project);
    }

    private function sprint(): Sprint
    {
        return Sprint::factory()->create(['project_id' => $this->project->id]);
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
    }

    /** @return int how many emails left */
    private function sent(): int
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->count();
    }

    private function assertGoneWithoutAFailure(): void
    {
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    /** @return array<string, array{int, int}> */
    public static function ages(): array
    {
        return ['within a day' => [23, 1], 'after a day' => [25, 0]];
    }

    #[DataProvider('ages')]
    public function test_a_live_update_is_pushed_only_within_a_day(int $hours, int $pushed): void
    {
        $calls = 0;
        $this->queueLiveUpdateThat(function () use (&$calls) {
            $calls++;
        });

        $this->travel($hours)->hours();
        $this->work();

        $this->assertSame($pushed, $calls);
        $this->assertGoneWithoutAFailure();
    }

    #[DataProvider('ages')]
    public function test_a_queued_email_is_sent_only_within_a_day(int $hours, int $sent): void
    {
        $this->user->notify(new SprintReadyForReview($this->sprint()));
        $this->user->notify(new ProjectInvitation($this->project, 'developer', $this->user));

        $this->travel($hours)->hours();
        $this->work();
        $this->work();

        $this->assertSame(2 * $sent, $this->sent());
        $this->assertGoneWithoutAFailure();
    }

    public function test_a_drop_is_not_logged(): void
    {
        $this->queueLiveUpdate();
        $this->user->notify(new SprintReadyForReview($this->sprint()));
        Log::spy();

        $this->travel(2)->days();
        $this->work();
        $this->work();

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');
        $this->assertGoneWithoutAFailure();
    }

    public function test_the_age_counts_from_when_it_was_queued_not_from_its_last_try(): void
    {
        $calls = 0;
        $this->queueLiveUpdateThat(function () use (&$calls) {
            $calls++;
            throw new RuntimeException('Reverb is down');
        });

        $this->travel(23)->hours();
        $this->work();
        $this->assertSame(1, $calls);
        $this->assertDatabaseCount('jobs', 1);

        $this->travel(2)->hours();
        $this->work();
        $this->assertSame(1, $calls);
        $this->assertGoneWithoutAFailure();
    }

    public function test_within_the_day_it_is_still_tried_three_times(): void
    {
        $calls = 0;
        $this->queueLiveUpdateThat(function () use (&$calls) {
            $calls++;
            throw new RuntimeException('Reverb is down');
        });

        for ($try = 0; $try < 4; $try++) {
            $this->work();
            $this->travel(1)->minutes();
        }

        $this->assertSame(3, $calls);
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    public function test_an_old_email_about_something_deleted_since_is_no_failure_either(): void
    {
        $sprint = $this->sprint();
        $this->user->notify(new SprintReadyForReview($sprint));
        $sprint->delete();

        $this->travel(2)->days();
        $this->work();

        $this->assertSame(0, $this->sent());
        $this->assertGoneWithoutAFailure();
    }

    public function test_everything_that_is_queued_has_the_limit(): void
    {
        $queued = collect(File::allFiles(app_path()))
            ->map(fn ($file) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
            ->filter(fn (string $class) => class_exists($class) && is_subclass_of($class, ShouldQueue::class))
            ->values();

        $this->assertGreaterThanOrEqual(3, $queued->count());
        foreach ($queued as $class) {
            $object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $this->assertTrue(method_exists($object, 'middleware'), "{$class} has no 1-day limit (DropWhenStale).");
            $this->assertContainsOnlyInstancesOf(DropWhenStale::class, $object->middleware());
            $this->assertNotEmpty($object->middleware());
        }
    }

    /**
     * Queue a live update whose push calls $push, in place of the broadcast.
     */
    private function queueLiveUpdateThat(callable $push): void
    {
        Event::listen(ProjectChanged::class, $push);
        $this->queueLiveUpdate();
    }
}
