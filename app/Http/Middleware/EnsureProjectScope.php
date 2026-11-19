<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Support\TokenScope;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The agent surface's project gate.
 *
 * A token carries a plain project scope: one `project:<id>` entry per project
 * its owning human selected at issue time (see TokenScope). This middleware only
 * checks that the project in the URL is within that scope. WHAT the agent may do there is decided by the owner's LIVE role in
 * the controllers' policies, not by the token. There is no wildcard: a token
 * reaches exactly the projects it names.
 *
 * Runs after auth:sanctum + authvia:token, so the caller always holds a personal
 * access token by the time we get here.
 */
class EnsureProjectScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token) {
            abort(401);
        }

        $project = $request->route('project');
        if (is_string($project)) {
            $project = Project::where('slug', $project)->first();
        }

        if (! $project instanceof Project) {
            abort(403);
        }

        if ($token instanceof PersonalAccessToken && TokenScope::covers($token, $project)) {
            return $next($request);
        }

        abort(403, 'Token is not scoped to this project.');
    }
}
