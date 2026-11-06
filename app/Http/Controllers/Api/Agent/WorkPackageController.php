<?php

namespace App\Http\Controllers\Api\Agent;

use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesWorkPackages;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * The agent-facing work package surface. An agent is a token acting as its human, so it
 * works the work packages assigned to that human: list (`?assignee=me`), claim, start,
 * hand over, finish. Every write goes through ManagesWorkPackages +
 * WorkPackagePolicy — the same rules as the human surface, judged by the owner's
 * LIVE role. Payloads are lean (no `can` block), like the other agent endpoints.
 */
class WorkPackageController extends Controller
{
    use ManagesWorkPackages;

    /**
     * Every work package on the project, ordered by sprint slug then position, with
     * optional `assignee=me` and `status=a,b` filters.
     */
    public function projectIndex(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        $statuses = $this->statusFilter($request);

        $workPackages = WorkPackage::query()
            ->select('work_packages.*')
            ->join('sprints', 'sprints.id', '=', 'work_packages.sprint_id')
            ->where('sprints.project_id', $project->id)
            ->when($request->query('assignee') === 'me', fn ($q) => $q->where('work_packages.assignee_id', $this->actor($request)->id))
            ->when($statuses !== null, fn ($q) => $q->whereIn('work_packages.status', $statuses))
            ->orderBy('sprints.slug')
            ->orderBy('work_packages.position')
            ->with(['assignee', 'sprint', 'story', 'repository'])
            ->withCount('comments')
            ->get();

        return response()->json([
            'data' => $workPackages->map(fn (WorkPackage $workPackage) => $this->present($workPackage))->values(),
        ]);
    }

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json([
            'data' => $this->workPackagesFor($project, $sprint)->map(fn (WorkPackage $workPackage) => $this->present($workPackage))->values(),
        ]);
    }

    /**
     * One work package in full: the sprint read carries only references, so this is
     * where an agent reads the description and the checklist when it needs them.
     */
    public function show(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return response()->json(['data' => $this->present($workPackage->setRelation('sprint', $sprint)->loadCount('comments'))]);
    }

    public function store(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->createWorkPackage($request, $project, $sprint);

        return response()->json(['data' => $this->present($workPackage->load('assignee'))], 201);
    }

    public function update(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->updateWorkPackage($request, $project, $sprint, $workPackage);

        return response()->json(['data' => $this->present($workPackage->load('assignee'))]);
    }

    public function assign(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $workPackage = $this->assignWorkPackage($request, $project, $sprint, $workPackage);

        return response()->json(['data' => $this->present($workPackage)]);
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): Response
    {
        $this->guardProjectVisible($request, $project);
        $sprint->setRelation('project', $project);
        $workPackage->setRelation('sprint', $sprint);
        $this->authorize('delete', $workPackage);

        $workPackage->delete();
        ProjectChanged::send($project, $workPackage);

        return response()->noContent();
    }

    /**
     * The lean agent shape: the work package plus its sprint's slug, so a project-wide
     * list tells the agent where each work package lives.
     *
     * @return array<string, mixed>
     */
    private function present(WorkPackage $workPackage): array
    {
        return [
            'id' => $workPackage->id,
            'sprint' => $workPackage->sprint->slug,
            'sprint_id' => $workPackage->sprint_id,
            'position' => $workPackage->position,
            'title' => $workPackage->title,
            'description' => $workPackage->description,
            'checklist' => $workPackage->checklist ?? [],
            'module' => $workPackage->module,
            'repository' => $workPackage->repository?->name,
            'comment_count' => $workPackage->comments_count ?? $workPackage->comments()->count(),
            'status' => $workPackage->status,
            'story' => $workPackage->story?->slug,
            'assignee' => $workPackage->assignee ? [
                'id' => $workPackage->assignee->id,
                'name' => $workPackage->assignee->name,
            ] : null,
            'created_at' => $workPackage->created_at,
            'updated_at' => $workPackage->updated_at,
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
        $unknown = array_diff($statuses, WorkPackageStatus::all());

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'status' => 'Unknown status: '.implode(', ', $unknown).'. Use '.implode(', ', WorkPackageStatus::all()).'.',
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
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
