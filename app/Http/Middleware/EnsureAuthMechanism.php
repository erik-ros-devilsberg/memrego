<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforce strict separation between the two auth mechanisms Sanctum supports
 * (story 22 part 2). One installation serves both a token-authed agent surface
 * (/api/agent/v1/*) and a session-authed human dashboard API — but neither may
 * reach the other's routes.
 *
 *   authvia:token   → the caller must hold a personal access token (an agent).
 *   authvia:session → the caller must be session/cookie authed (a human).
 *
 * Runs after auth:sanctum, so the request is always authenticated by the time
 * we get here; we only police *which* mechanism was used. A mismatch is a 403
 * (authenticated, but not on your surface), never a 401.
 */
class EnsureAuthMechanism
{
    public function handle(Request $request, Closure $next, string $mechanism): Response
    {
        // A session-authed user carries a TransientToken; only a real agent
        // carries a PersonalAccessToken.
        $isToken = $request->user()?->currentAccessToken() instanceof PersonalAccessToken;

        $ok = match ($mechanism) {
            'token' => $isToken,
            'session' => ! $isToken,
            default => false,
        };

        if (! $ok) {
            abort(403, 'This endpoint is not available for your authentication method.');
        }

        return $next($request);
    }
}
