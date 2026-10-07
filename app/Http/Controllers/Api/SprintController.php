<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\SyncsSprintStories;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseSprintRequest;
use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\UserStoryStatus;
use App\Models\WorkPackageStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SprintController extends Controller
{
    use SyncsSprintStories;

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $sprints = $this->withSummary($project->sprints())
            ->orderBy('slug')
            ->get()
            // Hand every row the already-bound project so the `can` checks don't
            // lazy-load it once per sprint.
            ->each(fn (Sprint $sprint) => $sprint->setRelation('project', $project))
            ->map(fn (Sprint $sprint) => $this->present($request, $sprint));

        return response()->json(['data' => $sprints]);
    }

    public function show(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $summary = $this->withSummary($project->sprints())->with('stories')->findOrFail($sprint->id);

        return response()->json(['data' => $this->present($request, $summary)]);
    }

    public function store(StoreSprintRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('create', [Sprint::class, $project]);

        $sprint = $project->sprints()->create(
            $request->safe()->except('stories') + ['shaped_by' => $request->user()->id],
        );

        $this->syncStories($sprint, $project, $request->input('stories'));
        $this->cascadeStoryStatuses($sprint);

        // Reload so the DB default (status `proposed`) is reflected in the response.
        return response()->json(['data' => $sprint->fresh()->load('stories')], 201);
    }

    public function update(UpdateSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update($request->safe()->except('stories'));

        if ($request->has('stories')) {
            $this->syncStories($sprint, $project, $request->input('stories'));
        }

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * The list and show shape: the sprint plus who shaped and closed it, its work
     * package counts, and what the viewer may do with it.
     *
     * @return array<string, mixed>
     */
    private function present(Request $request, Sprint $sprint): array
    {
        $user = $request->user();

        return $sprint->toArray() + [
            'shaped_by_name' => $sprint->shapedBy?->name,
            'closed_by_name' => $sprint->closedBy?->name,
            'can' => [
                'update' => $user->can('update', $sprint),
                'approve' => $user->can('approve', $sprint),
                'close' => $user->can('close', $sprint),
            ],
        ];
    }

    /**
     * Eager-load what present() reads, so a list costs a fixed number of queries.
     */
    private function withSummary($query)
    {
        return $query
            ->with(['shapedBy:id,name', 'closedBy:id,name'])
            ->withCount([
                'stories',
                'workPackages',
                'workPackages as work_packages_done_count' => fn ($q) => $q->where('status', WorkPackageStatus::DONE),
            ]);
    }

    public function approve(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('approve', $sprint);

        $sprint->update([
            'status' => SprintStatus::APPROVED,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * The product owner closes the sprint, deciding per unfinished item what happens: each story,
     * open criterion and open work package carries an explicit choice (validated, and gated, in
     * CloseSprintRequest). Everything applies in one transaction. The closed sprint keeps its
     * story links as history.
     */
    public function close(CloseSprintRequest $request, Project $project, Sprint $sprint): JsonResponse
    {
        DB::transaction(function () use ($request, $project, $sprint) {
            $next = fn (string $slug) => $project->sprints()->where('slug', $slug)->firstOrFail();

            $this->closeStories($sprint, $request->validated('unfinished') ?? [], $next);
            $this->closeCriteria($sprint, $request->validated('criteria') ?? [], $next);
            $this->closeWorkPackages($sprint, $request->validated('work_packages') ?? [], $next);

            $sprint->update([
                'acceptance_criteria' => $sprint->acceptance_criteria,
                'status' => SprintStatus::DONE,
                'closed_by' => $request->user()->id,
                'closed_at' => now(),
            ]);
        });

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * Accept a story, send it to the backlog, or move it into another open sprint.
     * Per-story updates so the story's requests follow (model hook).
     */
    private function closeStories(Sprint $sprint, array $choices, callable $next): void
    {
        foreach ($sprint->stories()->whereIn('slug', array_keys($choices))->get() as $story) {
            $target = $choices[$story->slug];

            if ($target === CloseSprintRequest::ACCEPT || $target === CloseSprintRequest::BACKLOG) {
                $story->update(['status' => $target === CloseSprintRequest::ACCEPT ? UserStoryStatus::DONE : UserStoryStatus::BACKLOG]);

                continue;
            }

            $into = $next($target);
            $into->stories()->syncWithoutDetaching([$story->id]);
            $story->update(['status' => $into->status === SprintStatus::PROPOSED
                ? UserStoryStatus::SHAPING
                : UserStoryStatus::IN_SPRINT]);
        }
    }

    /**
     * Mark an open criterion met, waive it, or carry it into another open sprint. Waived and
     * carried criteria stay on the closed sprint, flagged, as the record of what was decided.
     */
    private function closeCriteria(Sprint $sprint, array $choices, callable $next): void
    {
        $criteria = $sprint->acceptance_criteria ?? [];

        foreach ($choices as $index => $target) {
            if (! isset($criteria[$index])) {
                continue;
            }

            if ($target === CloseSprintRequest::MET) {
                $criteria[$index]['done'] = true;
            } elseif ($target === CloseSprintRequest::WAIVED) {
                $criteria[$index]['waived'] = true;
            } else {
                $into = $next($target);
                $into->update(['acceptance_criteria' => [
                    ...($into->acceptance_criteria ?? []),
                    ['text' => $criteria[$index]['text'], 'done' => false],
                ]]);
                $criteria[$index]['carried_to'] = $target;
            }
        }

        $sprint->acceptance_criteria = $criteria;
    }

    /**
     * Finish, delete or move an open work package. A moved work package keeps its story link
     * only when that story is in the target sprint too (the link must stay within the sprint).
     */
    private function closeWorkPackages(Sprint $sprint, array $choices, callable $next): void
    {
        foreach ($sprint->workPackages()->whereIn('id', array_keys($choices))->orderBy('position')->get() as $workPackage) {
            $target = $choices[$workPackage->id];

            if ($target === CloseSprintRequest::DONE) {
                $workPackage->update(['status' => WorkPackageStatus::DONE]);
            } elseif ($target === CloseSprintRequest::DROP) {
                $workPackage->delete();
            } else {
                $into = $next($target);
                $keepsStory = $workPackage->user_story_id !== null
                    && $into->stories()->whereKey($workPackage->user_story_id)->exists();

                $workPackage->update([
                    'sprint_id' => $into->id,
                    'position' => ($into->workPackages()->max('position') ?? 0) + 1,
                    'user_story_id' => $keepsStory ? $workPackage->user_story_id : null,
                ]);
            }
        }
    }

    public function cancel(Request $request, Project $project, Sprint $sprint): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('update', $sprint);

        $sprint->update(['status' => SprintStatus::CANCELLED]);

        $this->cascadeStoryStatuses($sprint);

        return response()->json(['data' => $sprint->fresh()->load('stories')]);
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $request->user()->can('view', $project)) {
            abort(404);
        }
    }
}
