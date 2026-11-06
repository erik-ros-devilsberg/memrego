<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDefinitionOfDoneRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The project's Definition of Done for agents: any member reads it, product
 * owners and developers replace it (`editDefinitionOfDone`), as on the human
 * surface.
 */
class DefinitionOfDoneController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json(['data' => $project->definition_of_done ?? []]);
    }

    public function update(UpdateDefinitionOfDoneRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('editDefinitionOfDone', $project);

        $project->update(['definition_of_done' => $request->validated('items')]);
        ProjectChanged::send($project, $project);

        return response()->json(['data' => $project->definition_of_done]);
    }

    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
