<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesSprintTasks;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\SprintTaskStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The agent-facing task surface. An agent is a token acting as its human, so it
 * works the tasks assigned to that human: list (`?assignee=me`), claim, start,
 * hand over, finish. Every write goes through ManagesSprintTasks +
 * SprintTaskPolicy — the same rules as the human surface, judged by the owner's
 * LIVE role. Payloads are lean (no `can` block), like the other agent endpoints.
 */
class SprintTaskController extends Controller
{
    use ManagesSprintTasks;

    /**
     * Every task on the project, ordered by sprint slug then position, with
     * optional `assignee=me` and `status=a,b` filters.
     */
    public function projectIndex(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $statuses = $this->statusFilter($request);

        $tasks = SprintTask::query()
            ->select('sprint_tasks.*')
            ->join('sprints', 'sprints.id', '=', 'sprint_tasks.sprint_id')
            ->where('sprints.project_id', $project->id)
            ->when($request->query('assignee') === 'me', fn ($q) => $q->where('sprint_tasks.assignee_id', $request->user()->id))
            ->when($statuses !== null, fn ($q) => $q->whereIn('sprint_tasks.status', $statuses))
            ->orderBy('sprints.slug')
            ->orderBy('sprint_tasks.position')
            ->with(['assignee', 'sprint'])
            ->get();

        return response()->json([
            'data' => $tasks->map(fn (SprintTask $task) => $this->present($task))->values(),
        ]);
    }

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        return response()->json([
            'data' => $this->tasksFor($project, $sprint)->map(fn (SprintTask $task) => $this->present($task))->values(),
        ]);
    }

    public function store(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->createTask($request, $project, $sprint);

        return response()->json(['data' => $this->present($task->load('assignee'))], 201);
    }

    public function update(Request $request, Project $project, Sprint $sprint, SprintTask $task): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->updateTask($request, $project, $sprint, $task);

        return response()->json(['data' => $this->present($task->load('assignee'))]);
    }

    public function assign(Request $request, Project $project, Sprint $sprint, SprintTask $task): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $task = $this->assignTask($request, $project, $sprint, $task);

        return response()->json(['data' => $this->present($task)]);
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
     * The lean agent shape: the task plus its sprint's slug, so a project-wide
     * list tells the agent where each task lives.
     *
     * @return array<string, mixed>
     */
    private function present(SprintTask $task): array
    {
        return [
            'id' => $task->id,
            'sprint' => $task->sprint->slug,
            'sprint_id' => $task->sprint_id,
            'position' => $task->position,
            'text' => $task->text,
            'status' => $task->status,
            'assignee' => $task->assignee ? [
                'id' => $task->assignee->id,
                'name' => $task->assignee->name,
            ] : null,
            'created_at' => $task->created_at,
            'updated_at' => $task->updated_at,
        ];
    }

    /**
     * Parse `?status=open,in_progress` into a validated list, or null when absent.
     *
     * @return list<string>|null
     */
    private function statusFilter(Request $request): ?array
    {
        if (! $request->filled('status')) {
            return null;
        }

        $statuses = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('status')))));
        $unknown = array_diff($statuses, SprintTaskStatus::all());

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'status' => 'Unknown status: '.implode(', ', $unknown).'. Use '.implode(', ', SprintTaskStatus::all()).'.',
            ]);
        }

        return $statuses;
    }

    /**
     * A project the token owner cannot view returns 404 (don't leak existence),
     * matching the other agent controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
