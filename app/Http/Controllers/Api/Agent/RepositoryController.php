<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The project's repositories for agents: any member reads them, to name one on
 * a work package. Writing them is for the dashboard.
 */
class RepositoryController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }

        return response()->json(['data' => $project->repositories
            ->map(fn (Repository $repository) => $repository->only(['id', 'name', 'url', 'default_branch']))
            ->values()]);
    }
}
