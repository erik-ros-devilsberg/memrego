<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A project the user may not see does not exist for them: every route under
 * `{project}` answers 404 (never 403, which would say the slug exists), on
 * both surfaces and whatever the method. It runs ahead of the controller, so
 * ahead of policies, validation and the archived refusal (`project.writable`).
 * The one check of its kind: controllers do not repeat it. Routes without a
 * project pass.
 */
class EnsureProjectVisible
{
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');
        if (is_string($project)) {
            $project = Project::where('slug', $project)->first();
        }

        if ($project instanceof Project && ! $request->user()?->can('view', $project)) {
            abort(404);
        }

        return $next($request);
    }
}
