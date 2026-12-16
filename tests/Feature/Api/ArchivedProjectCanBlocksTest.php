<?php

namespace Tests\Feature\Api;

use App\Models\Milestone;
use App\Models\Project;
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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The dashboard hides a control when its `can` flag is false. On an archived
 * project every row's flags are false, so no create, edit, delete, accept,
 * triage, vote or comment control shows; only reactivation (and what the
 * viewer may read) stays. This reads every session GET route of the project,
 * so a row added later is covered.
 */
class ArchivedProjectCanBlocksTest extends TestCase
{
    use RefreshDatabase;

    private const STILL_ALLOWED = ['reactivate', 'view_sprints', 'view_roadmaps'];

    private Project $project;

    private User $owner;

    /** @var array<string, int|string> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
        $developer = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($developer->id, ['role' => 'developer']);

        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $sprint->stories()->save($story);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'user_story_id' => $story->id, 'assignee_id' => $this->owner->id]);
        $submission = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->owner->id]);
        $roadmap = Roadmap::factory()->create(['project_id' => $this->project->id]);
        $milestone = Milestone::factory()->create(['roadmap_id' => $roadmap->id]);
        $comment = ['user_id' => $this->owner->id, 'body' => 'Mine'];
        foreach ([$story, $submission, $roadmap, $milestone, $workPackage] as $owner) {
            $owner->comments()->create($comment);
        }
        AgentToken::mint($this->owner, 'agent', [$this->project]);

        $this->ids = [
            'project' => $this->project->slug,
            'story' => $story->slug,
            'sprint' => $sprint->slug,
            'workPackage' => $workPackage->id,
            'submission' => $submission->id,
            'roadmap' => $roadmap->id,
            'milestone' => $milestone->id,
        ];
    }

    /**
     * Every JSON response of the session surface's project reads.
     *
     * @return array<string, TestResponse>
     */
    private function reads(User $viewer): array
    {
        $responses = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/projects/{project') || ! in_array('GET', $route->methods(), true) || str_contains($uri, '{image}')) {
                continue;
            }
            // Chats carry no `can` flags and are private to the token's owner.
            if (str_contains($uri, '/chats')) {
                continue;
            }
            $url = '/'.preg_replace_callback('/\{(\w+)(?::\w*)?\}/', fn (array $m) => (string) $this->ids[$m[1]], $uri);
            $responses[$url] = $this->actingAs($viewer)->getJson($url)->assertOk();
        }
        $responses['/api/projects'] = $this->actingAs($viewer)->getJson('/api/projects')->assertOk();

        return $responses;
    }

    /**
     * Every `can.*` and `meta.can_*` flag in a payload, by path.
     *
     * @return array<string, bool>
     */
    private function flags(mixed $payload, string $path = ''): array
    {
        if (! is_array($payload)) {
            return [];
        }
        $flags = [];
        foreach ($payload as $key => $value) {
            $here = $path === '' ? (string) $key : "{$path}.{$key}";
            if ($key === 'can' && is_array($value)) {
                foreach ($value as $name => $flag) {
                    $flags["{$here}.{$name}"] = $flag;
                }
            } elseif (is_string($key) && str_starts_with($key, 'can_') && is_bool($value)) {
                $flags[$here] = $value;
            } else {
                $flags += $this->flags($value, $here);
            }
        }

        return $flags;
    }

    /**
     * @return array<string, bool>
     */
    private function allFlags(User $viewer): array
    {
        $flags = [];
        foreach ($this->reads($viewer) as $url => $response) {
            foreach ($this->flags($response->json()) as $path => $flag) {
                $flags["{$url} {$path}"] = $flag;
            }
        }

        return $flags;
    }

    public function test_an_active_project_offers_its_controls(): void
    {
        $flags = $this->allFlags(User::factory()->create(['is_admin' => true]));

        $this->assertGreaterThan(40, count($flags));
        $this->assertContains(true, $flags);
    }

    public function test_every_flag_on_an_archived_project_is_false_but_reactivation_for_an_admin_and_its_owner(): void
    {
        $this->project->update(['status' => 'archived']);

        foreach ([User::factory()->create(['is_admin' => true]), $this->owner] as $viewer) {
            $flags = $this->allFlags($viewer);
            $this->assertGreaterThan(40, count($flags));
            foreach ($flags as $path => $flag) {
                if (in_array(substr($path, strrpos($path, '.') + 1), self::STILL_ALLOWED, true)) {
                    continue;
                }
                $this->assertFalse($flag, "{$path} is still true");
            }
        }
    }

    public function test_an_archived_project_offers_reactivation_to_who_may_reactivate(): void
    {
        $this->project->update(['status' => 'archived']);
        $developer = $this->project->users()->wherePivot('role', 'developer')->first();
        $show = route('api.projects.show', $this->project->slug);

        $this->actingAs($this->owner)->getJson($show)->assertJsonPath('data.can.reactivate', true);
        $this->actingAs($developer)->getJson($show)->assertJsonPath('data.can.reactivate', false);
    }

    public function test_an_active_project_offers_no_reactivation_but_comments_and_votes(): void
    {
        $this->actingAs($this->owner)->getJson(route('api.projects.show', $this->project->slug))
            ->assertJsonPath('data.can.reactivate', false)
            ->assertJsonPath('data.can.comment', true);
        $this->actingAs($this->owner)->getJson("/api/projects/{$this->project->slug}/submissions/{$this->ids['submission']}")
            ->assertJsonPath('data.can.vote', true);
    }
}
