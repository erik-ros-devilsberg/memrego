<?php

namespace Tests\Feature\Api;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * An archived project is read only on both surfaces. This sweeps the live route
 * table: every write route under a project (session and agent) is a 403 on an
 * archived project, for an admin and an agent of its product owner alike, so a
 * route added later is covered without touching this test. Reactivation is the
 * one write that goes through, and afterwards every write works again.
 */
class ArchivedProjectWritesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    /** @var array<string, int|string> */
    private array $ids;

    private string $agentToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner', $this->project);
        $developer = $this->member('developer', $this->project);

        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $this->owner->id]);
        $submission = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->owner->id]);
        $roadmap = Roadmap::factory()->create(['project_id' => $this->project->id]);
        $milestone = Milestone::factory()->create(['roadmap_id' => $roadmap->id]);
        $comment = ['user_id' => $this->owner->id, 'body' => 'Mine'];
        $token = AgentToken::mint($this->owner, 'agent', [$this->project]);
        $this->agentToken = $token->plainTextToken;

        $this->ids = [
            'project' => $this->project->slug,
            'story' => $story->slug,
            'sprint' => $sprint->slug,
            'workPackage' => $workPackage->id,
            'submission' => $submission->id,
            'roadmap' => $roadmap->id,
            'milestone' => $milestone->id,
            'user' => $developer->id,
            'token' => $token->accessToken->id,
            'repository' => Repository::factory()->create(['project_id' => $this->project->id])->id,
            'image' => $submission->images()->create(['path' => 'x.webp', 'width' => 1, 'height' => 1, 'size' => 1])->id,
            'stories/comment' => $story->comments()->create($comment)->id,
            'submissions/comment' => $submission->comments()->create($comment)->id,
            'sprints/comment' => $sprint->comments()->create($comment)->id,
            'roadmaps/comment' => $roadmap->comments()->create($comment)->id,
            'milestones/comment' => $milestone->comments()->create($comment)->id,
            'work-packages/comment' => $workPackage->comments()->create($comment)->id,
        ];
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * Every write route under a project, on one surface; the project's own
     * delete (it archives) last.
     *
     * @return list<array{0: string, 1: string}> one method and the URL per route
     */
    private function writes(string $prefix): array
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), $prefix))
            ->filter(fn (Route $route) => str_contains($route->uri(), '{project'))
            ->sortBy(fn (Route $route) => $route->uri() === 'api/projects/{project:slug}' ? 1 : 0);

        $writes = [];
        foreach ($routes as $route) {
            $method = collect($route->methods())->first(fn (string $m) => ! in_array($m, ['GET', 'HEAD'], true));
            if ($method !== null) {
                $writes[] = [$method, $this->url($route->uri())];
            }
        }

        return $writes;
    }

    private function url(string $uri): string
    {
        return '/'.preg_replace_callback('/\{(\w+)(?::\w*)?\}/', function (array $match) use ($uri) {
            if ($match[1] === 'comment') {
                preg_match('#([\w-]+)/\{\w+(?::\w*)?\}/comments/\{comment#', $uri, $owner);

                return (string) $this->ids["{$owner[1]}/comment"];
            }

            return (string) $this->ids[$match[1]];
        }, $uri);
    }

    private function asAdmin(): self
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function asAgent(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$this->agentToken}");
    }

    private function archive(): void
    {
        $this->project->update(['status' => 'archived']);
    }

    public function test_the_sweep_finds_the_write_routes_of_both_surfaces(): void
    {
        $this->assertGreaterThan(50, count($this->writes('api/projects/')));
        $this->assertGreaterThan(20, count($this->writes('api/agent/v1/projects/')));
    }

    public function test_every_session_write_to_an_archived_project_is_refused_admins_included(): void
    {
        $this->archive();
        $admin = $this->asAdmin();

        foreach ($this->writes('api/projects/') as [$method, $url]) {
            if ($method === 'PATCH' && $url === "/api/projects/{$this->project->slug}") {
                continue; // reactivation, below
            }
            $admin->json($method, $url)->assertStatus(403, "{$method} {$url}");
        }
    }

    public function test_every_agent_write_to_an_archived_project_is_refused(): void
    {
        $this->archive();
        $agent = $this->asAgent();

        foreach ($this->writes('api/agent/v1/projects/') as [$method, $url]) {
            $agent->json($method, $url)->assertStatus(403, "{$method} {$url}");
        }
    }

    public function test_an_archived_project_takes_only_reactivation(): void
    {
        $this->archive();
        $url = route('api.projects.update', $this->project->slug);

        $this->actingAs($this->owner)->patchJson($url, ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($this->owner)->patchJson($url, ['status' => 'active', 'name' => 'Renamed'])->assertForbidden();
        $this->actingAs($this->owner)->patchJson($url, ['status' => 'paused'])->assertForbidden();
        $this->actingAs($this->owner)->patchJson($url, ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertNotSame('Renamed', $this->project->fresh()->name);
    }

    public function test_every_write_works_again_after_reactivation(): void
    {
        $this->archive();
        $this->actingAs($this->owner)->patchJson(route('api.projects.update', $this->project->slug), ['status' => 'active'])->assertOk();

        $agent = $this->asAgent();
        foreach ($this->writes('api/agent/v1/projects/') as [$method, $url]) {
            $this->assertNotSame(403, $agent->json($method, $url)->status(), "{$method} {$url}");
        }

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->owner);
        foreach ($this->writes('api/projects/') as [$method, $url]) {
            if (str_contains($url, '/members/') || str_ends_with($url, '/approve') || $url === "/api/projects/{$this->project->slug}") {
                continue; // a product owner's own limits, not the archive (an admin's)
            }
            $this->assertNotSame(403, $this->json($method, $url)->status(), "{$method} {$url}");
        }
    }

    public function test_a_request_moves_neither_out_of_nor_into_an_archived_project(): void
    {
        $archived = Project::factory()->create(['status' => 'archived']);
        $archived->users()->attach($this->owner->id, ['role' => 'product-owner']);
        $move = fn (Project $from, int $submission, Project $to) => $this->actingAs($this->owner)
            ->putJson("/api/projects/{$from->slug}/submissions/{$submission}/project", ['project' => $to->slug]);

        $move($this->project, $this->ids['submission'], $archived)->assertForbidden();

        $stuck = Submission::factory()->create(['project_id' => $archived->id, 'user_id' => $this->owner->id]);
        $move($archived, $stuck->id, $this->project)->assertForbidden();

        $this->assertSame($this->project->id, Submission::find($this->ids['submission'])->project_id);
        $this->assertSame($archived->id, $stuck->fresh()->project_id);
    }

    public function test_someone_who_cannot_see_an_archived_project_still_gets_a_404(): void
    {
        $this->archive();

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->postJson("/api/projects/{$this->project->slug}/stories/{$this->ids['story']}/comments", ['body' => 'Hi'])
            ->assertNotFound();
    }
}
