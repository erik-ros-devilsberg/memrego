<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRepositoryRequest;
use App\Http\Requests\UpdateRepositoryRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\Repository;
use App\Models\WorkPackage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A project's repositories, written from its settings. They are read on the
 * project row, so every write answers with the row and tells the project.
 */
class RepositoryController extends Controller
{
    public function store(StoreRepositoryRequest $request, Project $project): JsonResponse
    {
        $this->guard($request, $project);

        $project->repositories()->create($request->validated());

        return $this->told($project)->setStatusCode(201);
    }

    public function update(UpdateRepositoryRequest $request, Project $project, Repository $repository): JsonResponse
    {
        $this->guard($request, $project);

        $repository->update($request->validated());

        // A work package shows its repository's name.
        return $this->told($project, $repository->wasChanged('name')
            ? $repository->workPackages->each(fn (WorkPackage $workPackage) => $workPackage->touch())
            : new Collection);
    }

    public function destroy(Request $request, Project $project, Repository $repository): JsonResponse
    {
        $this->guard($request, $project);

        if ($repository->workPackages()->exists()) {
            throw ValidationException::withMessages([
                'repository' => 'This repository has work packages. Move them to another repository first.',
            ]);
        }

        $repository->delete();

        return $this->told($project);
    }

    private function guard(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
        $this->authorize('update', $project);
    }

    /**
     * @param  Collection<int, WorkPackage>|null  $workPackages
     */
    private function told(Project $project, ?Collection $workPackages = null): JsonResponse
    {
        $project->touch();
        ProjectChanged::send($project, $project, $workPackages ?? []);

        return (new ProjectResource($project->freshOrFail()->loadCounts()))->response();
    }
}
