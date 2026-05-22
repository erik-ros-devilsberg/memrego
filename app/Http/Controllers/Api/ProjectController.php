<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $projects = $user->is_admin
            ? Project::orderBy('name')->get()
            : $user->projects()->orderBy('name')->get();

        return response()->json(['data' => $projects]);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        // 404 (rather than 403) when not visible — don't leak existence.
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }

        return response()->json(['data' => $project]);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $this->authorize('create', Project::class);

        $project = Project::create($request->validated() + ['config' => $request->input('config', [])]);

        return response()->json(['data' => $project], 201);
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $this->authorize('update', $project);

        $project->update($request->validated());

        return response()->json(['data' => $project->fresh()]);
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorize('delete', $project);

        $project->update(['status' => 'archived']);

        return response()->json(['data' => $project->fresh()]);
    }
}
