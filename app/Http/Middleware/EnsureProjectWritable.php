<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An archived project is read only: every write route under a project refuses
 * with 403, on both surfaces and for admins too. The one exception is the
 * project update, which takes reactivation (ProjectController checks it). The
 * policies say the same through their archived guard, for the `can` blocks;
 * this keeps a route that checks no write policy from slipping through.
 *
 * Someone who cannot see the project passes on to the controller's 404, so an
 * archived project's existence does not leak.
 */
class EnsureProjectWritable
{
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');
        if (is_string($project)) {
            $project = Project::where('slug', $project)->first();
        }

        if ($request->isMethodSafe()
            || ! $project instanceof Project
            || ! $project->isArchived()
            || $request->route()->getName() === 'api.projects.update'
            || ! $request->user()?->can('view', $project)) {
            return $next($request);
        }

        abort(403, 'This project is archived and read only.');
    }
}
