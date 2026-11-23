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
    public static function send(ShouldBroadcast $event): void
    {
        try {
            // A pending broadcast sends when it is destroyed, so it must go
            // inside the try.
            broadcast($event)->toOthers();
        } catch (Throwable $e) {
            Log::warning('Live update not sent', [
                'event' => method_exists($event, 'broadcastAs') ? $event->broadcastAs() : $event::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
