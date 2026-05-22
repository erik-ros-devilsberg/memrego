<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenAbility
{
    /**
     * Check the current Sanctum token carries the given ability template.
     *
     * Template format: `<resource>:<action>` with an optional `{slug}` placeholder
     * resolved from the request's `{project}` route binding. Examples:
     *   - `stories:read`            → `project:<slug>:stories:read`
     *   - `sprints:write`           → `project:<slug>:sprints:write`
     *   - `whoami`                  → `whoami` (no project scope)
     *
     * A wildcard ability `*` on the token always satisfies the check.
     */
    public function handle(Request $request, Closure $next, string $template): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token) {
            abort(401);
        }

        $abilities = $token->abilities ?? [];

        if (in_array('*', $abilities, true)) {
            return $next($request);
        }

        $needed = $this->resolve($template, $request);

        if ($needed !== null && in_array($needed, $abilities, true)) {
            return $next($request);
        }

        abort(403, 'Token does not carry the required ability.');
    }

    private function resolve(string $template, Request $request): ?string
    {
        if (str_starts_with($template, 'project:')) {
            $project = $request->route('project');
            $slug = $project instanceof Project ? $project->slug : (is_string($project) ? $project : null);

            if (! $slug) {
                return null;
            }

            return 'project:'.$slug.substr($template, strlen('project'));
        }

        return $template;
    }
}
