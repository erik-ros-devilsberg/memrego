<?php

namespace App\Jobs\Middleware;

use Closure;
use Illuminate\Contracts\Queue\Job;

/**
 * Drops a notification that waited on the queue for more than a day: by then a
 * reload or the next visit has told its news. Every queued job and
 * notification has it. The age counts from when it was queued (the payload's
 * `createdAt`, which a retry keeps) and is checked when a worker gets to it. A
 * dropped one counts as handled: nothing is logged, nothing has failed.
 *
 * Not `retryUntil()`: that replaces `tries` and records each drop as a failure.
 */
final class DropWhenStale
{
    private const SECONDS = 86400;

    /**
     * @param  object{job?: Job|null}  $job
     */
    public function handle(object $job, Closure $next): void
    {
        $queuedAt = ($job->job ?? null)?->payload()['createdAt'] ?? null;
        if ($queuedAt !== null && now()->getTimestamp() - (int) $queuedAt > self::SECONDS) {
            return;
        }

        $next($job);
    }
}
