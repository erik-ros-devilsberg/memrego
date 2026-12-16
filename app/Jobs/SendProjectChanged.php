<?php

namespace App\Jobs;

use App\Events\ProjectChanged;
use App\Jobs\Middleware\DropWhenStale;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One save's live update, off the request: who may see which of the changed
 * items (by the API's policies) and the push itself. The changes were taken
 * when the save happened, while the models still knew what changed; they
 * travel whole (no SerializesModels), so a deleted item still gates who hears
 * it. `socket` is the saving tab's, which the push skips. A push that fails
 * throws, so the queue tries again (three tries, backing off); the last
 * failure is logged with what it was about. One that waited more than a day is
 * dropped (DropWhenStale).
 */
class SendProjectChanged implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    /** @var list<int> Seconds before the second and third try. */
    public array $backoff = [5, 30];

    /**
     * @param  array<int, array<string, mixed>>  $changes
     */
    public function __construct(public Project $project, public array $changes, public ?string $socket) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new DropWhenStale];
    }

    public function handle(): void
    {
        ProjectChanged::broadcastTo($this->project, $this->changes, $this->socket);
    }

    public function failed(Throwable $error): void
    {
        Log::warning('Live update not sent', [
            'event' => 'project.changed',
            'project' => $this->project->slug,
            'error' => $error->getMessage(),
        ]);
    }
}
