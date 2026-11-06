<?php

namespace App\Live;

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Throwable;

/**
 * Whether a user is in the app right now: their own private channel
 * (`user.{id}`) has an open connection, asked of the push server (Reverb's
 * Pusher-compatible channel API) at the moment it matters. A push server that
 * cannot be asked (down, or broadcasting off) counts nobody as online, so a
 * notice falls back to email rather than going missing.
 */
class Presence
{
    public function isOnline(User $user): bool
    {
        try {
            $broadcaster = Broadcast::connection();
            if (! is_object($broadcaster) || ! method_exists($broadcaster, 'getPusher')) {
                return false;
            }

            return (bool) ($broadcaster->getPusher()->getChannelInfo('private-user.'.$user->id)->occupied ?? false);
        } catch (Throwable) {
            return false;
        }
    }
}
