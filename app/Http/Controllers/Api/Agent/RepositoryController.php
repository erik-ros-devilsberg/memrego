<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\RepositoryResource;
use App\Models\Project;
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
        return RepositoryResource::collection($project->repositories)->response();
    }
}
