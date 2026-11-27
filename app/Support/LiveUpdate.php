<?php

namespace App\Support;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a live update to everyone but the sender. A push server that is down
 * never fails the write that caused it: the failure is logged as a warning,
 * naming the event, and the request goes on.
 */
final class LiveUpdate
{
    /**
     * `toOthers` skips the tab of the current request (its `X-Socket-ID`); off
     * the request (a queued job) the event carries that socket already.
     */
    public static function send(ShouldBroadcast $event, bool $toOthers = true): void
    {
        try {
            // A pending broadcast sends when it is destroyed, so it must go
            // inside the try.
            $toOthers ? broadcast($event)->toOthers() : broadcast($event);
        } catch (Throwable $e) {
            Log::warning('Live update not sent', [
                'event' => method_exists($event, 'broadcastAs') ? $event->broadcastAs() : $event::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
