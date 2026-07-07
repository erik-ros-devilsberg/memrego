<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The agent surface's project gate.
 *
 * A token no longer carries per-action abilities — it carries a plain project
 * scope: one `project:<slug>` entry per project its owning human selected at
 * issue time. This middleware only checks that the project in the URL is within
 * that scope. WHAT the agent may do there is decided by the owner's LIVE role in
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
        $slug = $project instanceof Project
            ? $project->slug
            : (is_string($project) ? $project : null);

        if ($slug === null) {
            abort(403);
        }

        if (in_array("project:{$slug}", $token->abilities ?? [], true)) {
            return $next($request);
        }

        abort(403, 'Token is not scoped to this project.');
    }
}
