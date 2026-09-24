<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesSprintTasks;
use App\Http\Controllers\Controller;
use App\Http\Resources\SprintTaskResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sprint tasks on the human (session) surface. The rules live in
 * ManagesSprintTasks + SprintTaskPolicy, shared with the agent surface; this
 * controller adds the 404-for-non-members guard and the `can`-carrying payload.
 */
class SprintTaskController extends Controller
{
    use ManagesSprintTasks;

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => SprintTaskResource::collection($this->tasksFor($project, $sprint))->resolve($request),
        ]);
    }

    public function store(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->createTask($request, $project, $sprint);

        return (new SprintTaskResource($task->load('assignee')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Project $project, Sprint $sprint, SprintTask $task): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->updateTask($request, $project, $sprint, $task);

        return (new SprintTaskResource($task->load('assignee')))->response();
    }

    public function assign(Request $request, Project $project, Sprint $sprint, SprintTask $task): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->assignTask($request, $project, $sprint, $task);

        return (new SprintTaskResource($task))->response();
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, SprintTask $task): Response
    {
        $this->guardProjectVisible($request, $project);
        $sprint->setRelation('project', $project);
        $task->setRelation('sprint', $sprint);
        $this->authorize('delete', $task);

        $task->delete();

        return response()->noContent();
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
