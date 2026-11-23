<?php

namespace App\Http\Controllers\Api\Agent;

use App\Actions\WorkPackages\ClaimWorkPackage;
use App\Actions\WorkPackages\MoveWorkPackage;
use App\Actions\WorkPackages\ReleaseWorkPackage;
use App\Events\ProjectChanged;
use App\Http\Controllers\Concerns\ManagesWorkPackages;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignWorkPackageRequest;
use App\Http\Requests\StoreWorkPackageRequest;
use App\Http\Requests\UpdateWorkPackageRequest;
use App\Http\Resources\Agent\WorkPackageResource;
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

        return WorkPackageResource::collection($workPackages)->response();
    }

    public function index(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return WorkPackageResource::collection($this->workPackagesFor($project, $sprint))->response();
    }

    /**
     * One work package in full: the sprint read carries only references, so this is
     * where an agent reads the description and the checklist when it needs them.
     */
    public function show(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): JsonResponse
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);

        return (new WorkPackageResource($workPackage->setRelation('sprint', $sprint)->loadCount('comments')))->response();
    }

    public function store(StoreWorkPackageRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $workPackage = $this->createWorkPackage($request, $project, $sprint);

        return (new WorkPackageResource($workPackage->load('assignee')))->response()->setStatusCode(201);
    }

    public function update(UpdateWorkPackageRequest $request, Project $project, Sprint $sprint, WorkPackage $workPackage, MoveWorkPackage $move): JsonResponse
    {
        $workPackage = $this->updateWorkPackage($request, $project, $sprint, $workPackage, $move);

        return (new WorkPackageResource($workPackage->load('assignee')))->response();
    }

    public function assign(AssignWorkPackageRequest $request, Project $project, Sprint $sprint, WorkPackage $workPackage, ClaimWorkPackage $claim, ReleaseWorkPackage $release): JsonResponse
    {
        $workPackage = $this->assignWorkPackage($request, $project, $sprint, $workPackage, $claim, $release);

        return (new WorkPackageResource($workPackage))->response();
    }

    public function destroy(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): Response
    {
        $sprint->setRelation('project', $project);
        $workPackage->setRelation('sprint', $sprint);
        $this->authorize('delete', $workPackage);

        $workPackage->delete();
        ProjectChanged::send($project, $workPackage);

        return response()->noContent();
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
        $known = array_map(fn (WorkPackageStatus $status) => $status->value, WorkPackageStatus::all());
        $unknown = array_diff($statuses, $known);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'status' => 'Unknown status: '.implode(', ', $unknown).'. Use '.implode(', ', $known).'.',
            ]);
        }

        return $statuses;
    }
}
