<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateModuleTagsRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The project's module tags for agents: any member reads them (to tag work
 * packages), a product owner replaces them (project update policy).
 */
class ModuleTagController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $project->module_tags ?? []]);
    }

    public function update(UpdateModuleTagsRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $project);

        $project->update(['module_tags' => $request->validated('items')]);

        return response()->json(['data' => $project->module_tags]);
    }

    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
