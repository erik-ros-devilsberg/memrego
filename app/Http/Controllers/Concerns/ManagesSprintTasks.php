<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\SprintTask;
use App\Models\SprintTaskStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sprint-task reads and writes shared by the human and agent task controllers,
 * so both surfaces enforce exactly the same rules. Each method validates,
 * authorises through SprintTaskPolicy, and returns the model; the controller
 * decides the response shape. The using class must provide `authorize()`.
 */
trait ManagesSprintTasks
{
    /**
     * A sprint's tasks in position order, with assignees eager-loaded and the
     * already-bound sprint/project attached, so per-row checks never query.
     *
     * @return Collection<int, SprintTask>
     */
    protected function tasksFor(Project $project, Sprint $sprint): Collection
    {
        $sprint->setRelation('project', $project);

        return $sprint->tasks()
            ->with('assignee')
            ->get()
            ->each(fn (SprintTask $task) => $task->setRelation('sprint', $sprint));
    }

    /**
     * Append a new task (open, unassigned) at the end of the sprint.
     */
    protected function createTask(Request $request, Project $project, Sprint $sprint): SprintTask
    {
        $sprint->setRelation('project', $project);
        $this->authorize('create', [SprintTask::class, $sprint]);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:1000'],
        ]);

        $task = $sprint->tasks()->create([
            'text' => $data['text'],
            'position' => (int) $sprint->tasks()->max('position') + 1,
            'status' => SprintTaskStatus::OPEN,
        ]);

        return $this->withContext($task, $project, $sprint);
    }

    /**
     * Edit the text and/or change the status. Each field is authorised on its
     * own right, and the request is all-or-nothing.
     */
    protected function updateTask(Request $request, Project $project, Sprint $sprint, SprintTask $task): SprintTask
    {
        $this->withContext($task, $project, $sprint);

        $data = $request->validate([
            'text' => ['sometimes', 'required', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(SprintTaskStatus::all())],
        ]);

        if (array_key_exists('text', $data) || ! array_key_exists('status', $data)) {
            $this->authorize('update', $task);
        }
        if (array_key_exists('status', $data)) {
            $this->authorize('changeStatus', $task);

            if ($data['status'] === SprintTaskStatus::IN_PROGRESS && $task->assignee_id === null) {
                throw ValidationException::withMessages([
                    'status' => 'Only an assigned task can be in progress.',
                ]);
            }
        }

        $task->update($data);

        return $task;
    }

    /**
     * Set, change or clear the assignee. A change of person resets the task to
     * `open`; re-assigning the same person is a no-op.
     */
    protected function assignTask(Request $request, Project $project, Sprint $sprint, SprintTask $task): SprintTask
    {
        $this->withContext($task, $project, $sprint);

        $data = $request->validate([
            'user_id' => ['present', 'nullable', 'integer'],
        ]);

        $target = $data['user_id'] === null ? null : User::find($data['user_id']);
        $this->authorize('assign', [$task, $target]);

        if ($data['user_id'] !== null && ! $this->canHoldTasks($target, $project)) {
            throw ValidationException::withMessages([
                'user_id' => 'Only a developer or product-owner of this project can be assigned.',
            ]);
        }

        if ($task->assignee_id !== $target?->id) {
            // Compare-and-set: the write only lands if the assignee is still the
            // one this request authorised against. Parallel claims are the point
            // of tasks, so a loser must be told rather than silently overwrite.
            $changed = SprintTask::whereKey($task->id)
                ->where(fn ($q) => $task->assignee_id === null
                    ? $q->whereNull('assignee_id')
                    : $q->where('assignee_id', $task->assignee_id))
                ->update([
                    'assignee_id' => $target?->id,
                    'status' => SprintTaskStatus::OPEN,
                    'updated_at' => now(),
                ]);

            if ($changed === 0) {
                abort(409, 'The task was reassigned by someone else in the meantime. Reload it and try again.');
            }

            $task->refresh();
        }

        return $task->load('assignee');
    }

    private function canHoldTasks(?User $user, Project $project): bool
    {
        $role = $user?->roleOn($project);

        return $role === ProjectRole::PRODUCT_OWNER || $role === ProjectRole::DEVELOPER;
    }

    /**
     * Attach the bound sprint and project so the policy never reloads them.
     */
    private function withContext(SprintTask $task, Project $project, Sprint $sprint): SprintTask
    {
        $sprint->setRelation('project', $project);

        return $task->setRelation('sprint', $sprint);
    }
}
