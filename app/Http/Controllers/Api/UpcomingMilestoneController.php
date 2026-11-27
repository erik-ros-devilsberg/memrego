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
 * The Overview's milestone list: the dated milestones from today on, on the
 * chosen roadmap of each active project whose roadmaps the viewer may see,
 * earliest first. Human-only.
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

        $milestones = Milestone::query()
            ->whereNotNull('target_date')
            ->whereDate('target_date', '>=', today())
            ->whereHas('roadmap', fn ($roadmap) => $roadmap->where('chosen', true)->whereIn('project_id', $projects->modelKeys()))
            ->with('roadmap.project')
            ->orderBy('target_date')
            ->orderBy('position')
            ->get();

        return UpcomingMilestoneResource::collection($milestones)->response();
    }
}
