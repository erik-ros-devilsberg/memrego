<?php

namespace Tests\Feature\Access;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Repository;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Routing\Route;

/**
 * One of every item a project route can address, and the URL of a route with
 * them filled in: shared by the access sweeps.
 */
trait AccessFixture
{
    private const IMAGE = 'requests/x.webp';

    /**
     * Every API route as `METHOD uri` (the first method that is not HEAD).
     *
     * @param  iterable<Route>  $routes
     * @return list<string>
     */
    public static function keysOf(iterable $routes): array
    {
        $keys = [];
        foreach ($routes as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $method = collect($route->methods())->first(fn (string $m) => $m !== 'HEAD');
            $keys[] = "{$method} {$route->uri()}";
        }
        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * One of each item in the project: comments by the developer, the request
     * by the stakeholder, the work package the developer's.
     *
     * @return array<string, int|string>
     */
    private function stock(Project $project, User $developer, User $stakeholder): array
    {
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $stakeholder->id]);
        $roadmap = Roadmap::factory()->create(['project_id' => $project->id]);
        $milestone = Milestone::factory()->create(['roadmap_id' => $roadmap->id]);
        $image = $submission->images()->create(['path' => self::IMAGE, 'width' => 1, 'height' => 1, 'size' => 1]);
        $comment = ['user_id' => $developer->id, 'body' => 'A developer wrote this'];
        $token = $developer->tokens()->first() ?? AgentToken::mint($developer, 'agent', [$project])->accessToken;

        return [
            'project' => $project->slug,
            'story' => $story->slug,
            'sprint' => $sprint->slug,
            'workPackage' => $workPackage->id,
            'submission' => $submission->id,
            'roadmap' => $roadmap->id,
            'milestone' => $milestone->id,
            // A member's row (members routes) and an account (users routes): the stakeholder.
            'user' => $stakeholder->id,
            // The developer's own agent token.
            'token' => $token->id,
            'repository' => Repository::factory()->create(['project_id' => $project->id])->id,
            'image' => $image->id,
            'stories/comment' => $story->comments()->create($comment)->id,
            'submissions/comment' => $submission->comments()->create($comment)->id,
            'sprints/comment' => $sprint->comments()->create($comment)->id,
            'roadmaps/comment' => $roadmap->comments()->create($comment)->id,
            'milestones/comment' => $milestone->comments()->create($comment)->id,
            'work-packages/comment' => $workPackage->comments()->create($comment)->id,
            'story_id' => $story->id,
            'developer_id' => $developer->id,
        ];
    }

    /**
     * @param  array<string, int|string>  $ids
     */
    private function urlWith(string $uri, array $ids): string
    {
        return '/'.preg_replace_callback('/\{(\w+)(?::\w*)?\??\}/', function (array $match) use ($uri, $ids) {
            if ($match[1] === 'comment') {
                preg_match('#([\w-]+)/\{\w+(?::\w*)?\}/comments/\{comment#', $uri, $owner);

                return (string) $ids["{$owner[1]}/comment"];
            }

            return (string) $ids[$match[1]];
        }, $uri);
    }
}
