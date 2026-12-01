<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UpcomingMilestoneResource;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Overview's milestone list: every milestone not yet reached, on the
 * chosen roadmap of each active project whose roadmaps the viewer may see,
 * dated earliest first, then undated. Human-only.
 */
class UpcomingMilestoneController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        $projects = ($user->is_admin ? Project::query() : $user->projects())
            ->where('status', '!=', 'archived')
            ->get()
            ->filter(fn (Project $project) => $user->can('viewRoadmaps', [Roadmap::class, $project]));

        // Not reached yet, whatever the date: dated earliest first, then undated.
        $milestones = Milestone::query()
            ->whereNull('reached_at')
            ->whereHas('roadmap', fn ($roadmap) => $roadmap->where('chosen', true)->whereIn('project_id', $projects->modelKeys()))
            ->with('roadmap.project')
            ->orderByRaw('target_date is null')
            ->orderBy('target_date')
            ->orderBy('position')
            ->get();

        return UpcomingMilestoneResource::collection($milestones)->response();
    }
}
