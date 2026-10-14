<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use App\Models\UserStoryStatus;
use App\Models\WorkPackageStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The numbers on the project dashboard, counted in the database so the SPA never
 * loads full lists to count them. Requests are counted within the caller's
 * visibility (a product owner sees the whole queue, others their own), as the
 * submissions index does.
 */
class ProjectSummaryController extends Controller
{
    public function __invoke(Request $request, Project $project): JsonResponse
    {
        $user = $request->user();

        if (! $user->can('view', $project)) {
            abort(404);
        }

        $owns = $this->ownsProject($user, $project);
        $seesSprints = $user->can('viewSprints', [Sprint::class, $project]);

        return response()->json(['data' => [
            'requests' => $this->requests($user, $project, $owns),
            'backlog' => $project->stories()
                ->whereIn('status', [UserStoryStatus::BACKLOG, UserStoryStatus::SHAPING])
                ->count(),
            // A stakeholder gets no sprint data (SprintPolicy::viewSprints).
            ...($seesSprints ? ['sprints' => [
                'to_approve' => $project->sprints()->where('status', SprintStatus::PROPOSED)->count(),
                'in_review' => $project->sprints()->where('status', SprintStatus::REVIEW)->count(),
                'can_decide' => $owns,
            ]] : []),
            'running_sprint' => $seesSprints ? $this->runningSprint($project) : null,
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requests(User $user, Project $project, bool $owns): array
    {
        $visible = fn () => $project->submissions()
            ->when(! $owns, fn ($query) => $query->where('user_id', $user->id));

        $toDecide = $visible()->where('status', SubmissionStatus::NEW)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(type = ?) as bugs', [SubmissionType::BUG])
            ->selectRaw('min(created_at) as oldest_at')
            ->toBase()
            ->first();

        // There is no done-at stamp: a request's last update is when its story
        // was accepted, which is close enough for "done this week".
        return [
            'to_decide' => (int) $toDecide->total,
            'bugs' => (int) $toDecide->bugs,
            'features' => (int) $toDecide->total - (int) $toDecide->bugs,
            'oldest_at' => $toDecide->oldest_at === null ? null : Carbon::parse($toDecide->oldest_at)->toJSON(),
            'in_progress' => $visible()->where('status', SubmissionStatus::PROMOTED)->count(),
            'done_this_week' => $visible()->where('status', SubmissionStatus::DONE)
                ->where('updated_at', '>=', now()->subWeek())->count(),
            'can_triage' => $owns,
        ];
    }

    /**
     * The sprint being worked on: in progress first, then one in review. Null
     * when there is none.
     *
     * @return array<string, mixed>|null
     */
    private function runningSprint(Project $project): ?array
    {
        $sprint = $project->sprints()
            ->whereIn('status', [SprintStatus::IN_PROGRESS, SprintStatus::REVIEW])
            ->orderByRaw('field(status, ?, ?)', [SprintStatus::IN_PROGRESS, SprintStatus::REVIEW])
            ->orderBy('start_date')
            ->with(['stories' => fn ($query) => $query->orderBy('title')])
            ->first();

        if ($sprint === null) {
            return null;
        }

        $packages = $sprint->workPackages()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Each story's own work packages, counted in one query; loose work counts
        // for the sprint only.
        $perStory = $sprint->workPackages()->toBase()
            ->whereNotNull('user_story_id')
            ->selectRaw('user_story_id, count(*) as total')
            ->selectRaw('sum(status = ?) as done', [WorkPackageStatus::DONE])
            ->selectRaw('sum(status = ?) as in_progress', [WorkPackageStatus::IN_PROGRESS])
            ->groupBy('user_story_id')
            ->get()
            ->keyBy('user_story_id');

        return [
            'slug' => $sprint->slug,
            'name' => $sprint->name,
            'status' => $sprint->status,
            'start_date' => $sprint->start_date?->format('Y-m-d'),
            'end_date' => $sprint->end_date?->format('Y-m-d'),
            'work_packages' => [
                'total' => (int) $packages->sum(),
                'done' => (int) ($packages[WorkPackageStatus::DONE] ?? 0),
                'in_progress' => (int) ($packages[WorkPackageStatus::IN_PROGRESS] ?? 0),
                'open' => (int) ($packages[WorkPackageStatus::OPEN] ?? 0),
            ],
            'stories_accepted' => $sprint->stories->where('status', UserStoryStatus::DONE)->count(),
            'stories' => $sprint->stories->map(fn ($story) => [
                'slug' => $story->slug,
                'title' => $story->title,
                'status' => $story->status,
                'work_packages' => [
                    'total' => (int) ($perStory[$story->id]->total ?? 0),
                    'done' => (int) ($perStory[$story->id]->done ?? 0),
                    'in_progress' => (int) ($perStory[$story->id]->in_progress ?? 0),
                ],
            ])->values(),
        ];
    }

    /**
     * Product owners (and admins) see every request and decide on sprints.
     */
    private function ownsProject(User $user, Project $project): bool
    {
        return $user->is_admin || $user->roleOn($project) === 'product-owner';
    }
}
