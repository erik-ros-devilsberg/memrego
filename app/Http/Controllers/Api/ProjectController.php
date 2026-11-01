<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateDefinitionOfDoneRequest;
use App\Http\Requests\UpdateModuleTagsRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $projects = $user->is_admin
            ? Project::withCounts()->orderBy('name')->get()
            : $user->projects()->withCounts()->orderBy('name')->get();

        return ProjectResource::collection($projects)->response();
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        // 404 (rather than 403) when not visible — don't leak existence.
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }

        return (new ProjectResource($project->loadCounts()))->response();
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $this->authorize('create', Project::class);

        // Create the project and make its creator the product-owner in one
        // transaction, so a new project always has someone who can run it.
        $project = DB::transaction(function () use ($request) {
            $project = Project::create($request->validated() + ['config' => $request->input('config', [])]);
            $project->users()->attach($this->actor($request)->id, ['role' => 'product-owner']);

            return $project;
        });
        ProjectChanged::send($project, $project);

        return (new ProjectResource($project->loadCounts()))->response()->setStatusCode(201);
    }

    /**
     * An archived project is read only: the one change it takes is reactivation,
     * its status back to active and nothing else (403 otherwise).
     */
    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        if ($project->isArchived()) {
            $this->authorize('reactivate', $project);
            if ($request->validated() !== ['status' => 'active']) {
                abort(403, 'This project is archived and read only: reactivate it first.');
            }
        } else {
            $this->authorize('update', $project);
        }

        $project->update($request->validated());
        ProjectChanged::send($project, $project);

        return (new ProjectResource($project->freshOrFail()->loadCounts()))->response();
    }

    /**
     * Replace the project's Definition of Done. The team's call: product owners
     * and developers (`editDefinitionOfDone`); a non-member gets 404, not 403.
     */
    public function definitionOfDone(UpdateDefinitionOfDoneRequest $request, Project $project): JsonResponse
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
        $this->authorize('editDefinitionOfDone', $project);

        $project->update(['definition_of_done' => $request->validated('items')]);
        ProjectChanged::send($project, $project);

        return (new ProjectResource($project->freshOrFail()->loadCounts()))->response();
    }

    public function moduleTags(UpdateModuleTagsRequest $request, Project $project): JsonResponse
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
        $this->authorize('update', $project);

        $project->update(['module_tags' => $request->validated('items')]);
        ProjectChanged::send($project, $project);

        return (new ProjectResource($project->freshOrFail()->loadCounts()))->response();
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorize('delete', $project);

        $project->update(['status' => 'archived']);
        ProjectChanged::send($project, $project);

        return (new ProjectResource($project->freshOrFail()->loadCounts()))->response();
    }
}
