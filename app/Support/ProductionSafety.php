<?php

namespace App\Support;

use RuntimeException;

/**
 * Production must not run with settings that leak: debug pages show stack
 * traces and environment values, and a session cookie without `secure` can
 * travel over plain http. Checked at boot; refuses to start rather than run
 * unsafe. Other environments are not checked.
 */
final class ProductionSafety
{
    public static function check(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $problems = array_keys(array_filter([
            'APP_DEBUG must be false' => (bool) config('app.debug'),
            'SESSION_SECURE_COOKIE must be true' => config('session.secure') !== true,
        ]));

        if ($problems !== []) {
            throw new RuntimeException('Unsafe production settings: '.implode('; ', $problems).'. See .env.production.example.');
        }
    }
}
