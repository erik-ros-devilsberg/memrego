<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Repository;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent API's rows have explicit fields, the same in a list, on their own
 * and after a write: a new column or a loaded relation never ships by
 * accident. This pins the set for stories, sprints, work packages, comments
 * and repositories.
 */
class AgentShapeTest extends TestCase
{
    use RefreshDatabase;

    private const STORY = ['id', 'project_id', 'slug', 'title', 'description', 'acceptance_criteria', 'status', 'created_by', 'created_at', 'updated_at'];

    private const SPRINT = ['id', 'project_id', 'slug', 'name', 'goal', 'start_date', 'end_date', 'risks', 'status', 'shaped_by', 'approved_by', 'approved_at', 'closed_by', 'closed_at', 'created_at', 'updated_at'];

    private const WORK_PACKAGE = ['id', 'sprint', 'sprint_id', 'position', 'title', 'description', 'checklist', 'module', 'repository', 'comment_count', 'status', 'story', 'assignee', 'created_at', 'updated_at'];

    private string $base;

    private Project $project;

    private UserStory $story;

    private Sprint $sprint;

    private WorkPackage $workPackage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        Repository::factory()->create(['project_id' => $this->project->id]);
        $owner = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($owner->id, ['role' => 'product-owner']);
        $this->story = UserStory::factory()->for($this->project)->create(['status' => 'ready']);
        $this->sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $this->sprint->stories()->attach($this->story->id);
        $this->workPackage = WorkPackage::factory()->create(['sprint_id' => $this->sprint->id, 'user_story_id' => $this->story->id, 'assignee_id' => $owner->id]);
        $token = AgentToken::mint($owner, 'agent', [$this->project])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}");
        $this->base = "/api/agent/v1/projects/{$this->project->slug}";
    }

    private function assertKeys(array $expected, array $row, string $what): void
    {
        $actual = array_keys($row);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual, $what);
    }

    public function test_stories(): void
    {
        $this->assertKeys(self::STORY, $this->getJson("{$this->base}/stories")->json('data.0'), 'index');
        $this->assertKeys([...self::STORY, 'comment_count', 'sprint', 'submissions'], $this->getJson("{$this->base}/stories/{$this->story->slug}")->json('data'), 'show');
        $this->assertKeys(self::STORY, $this->postJson("{$this->base}/stories", ['slug' => '9-new', 'title' => 'New'])->assertCreated()->json('data'), 'store');
        $this->assertKeys(self::STORY, $this->patchJson("{$this->base}/stories/9-new", ['title' => 'Newer'])->assertOk()->json('data'), 'update');
    }

    public function test_sprints(): void
    {
        $storyRow = [...self::STORY, 'pivot'];
        $this->assertKeys([...self::SPRINT, 'stories_count'], $this->getJson("{$this->base}/sprints")->json('data.0'), 'index');

        $show = $this->getJson("{$this->base}/sprints/{$this->sprint->slug}")->json('data');
        $this->assertKeys([...self::SPRINT, 'stories', 'work_packages', 'definition_of_done'], $show, 'show');
        $this->assertKeys($storyRow, $show['stories'][0], 'show story');
        $this->assertKeys(['id', 'title', 'status', 'assignee_id', 'story', 'repository'], $show['work_packages'][0], 'show work package');

        $ready = UserStory::factory()->for($this->project)->create(['status' => 'ready']);
        $created = $this->postJson("{$this->base}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-23', 'end_date' => '2026-11-24', 'stories' => [$ready->slug],
        ])->assertCreated()->json('data');
        $this->assertKeys([...self::SPRINT, 'stories'], $created, 'store');
        $this->assertKeys($storyRow, $created['stories'][0], 'store story');
        $this->assertKeys([...self::SPRINT, 'stories'], $this->patchJson("{$this->base}/sprints/next", ['name' => 'Nexter'])->assertOk()->json('data'), 'update');
    }

    public function test_work_packages_comments_and_repositories(): void
    {
        $sprintBase = "{$this->base}/sprints/{$this->sprint->slug}/work-packages";
        $this->assertKeys(self::WORK_PACKAGE, $this->getJson("{$this->base}/work-packages")->json('data.0'), 'project index');
        $this->assertKeys(self::WORK_PACKAGE, $this->getJson($sprintBase)->json('data.0'), 'sprint index');
        $this->assertKeys(self::WORK_PACKAGE, $this->getJson("{$sprintBase}/{$this->workPackage->id}")->json('data'), 'show');

        $this->assertKeys(['id', 'body', 'author', 'agent', 'created_at', 'edited'], $this->postJson("{$this->base}/stories/{$this->story->slug}/comments", ['body' => 'Hi'])->assertCreated()->json('data'), 'story comment');
        $this->assertKeys(['id', 'body', 'author', 'agent', 'created_at'], $this->postJson("{$sprintBase}/{$this->workPackage->id}/comments", ['body' => 'Hi'])->assertCreated()->json('data'), 'work package comment');

        $this->assertKeys(['id', 'name', 'url'], $this->getJson("{$this->base}/repositories")->json('data.0'), 'repository');
    }
}
