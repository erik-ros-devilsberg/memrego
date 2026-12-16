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
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * A comment written by an agent names the agent (its token's name) together
 * with its human, as chat does. A person's comment names no agent. Revoking
 * the token keeps the comment and its agent's name.
 */
class CommentAgentTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $dev;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->dev = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->dev->id, ['role' => 'developer']);
    }

    private function asAgent(string $name = 'Builder'): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($this->dev, $name, [$this->project])->plainTextToken);
    }

    public function test_an_agent_story_comment_names_the_agent_on_both_surfaces(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);

        $this->asAgent('Builder')
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}/comments", ['body' => 'Done.'])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $this->dev->id)
            ->assertJsonPath('data.agent', 'Builder');

        $comment = $story->comments()->sole();
        $this->assertSame('Builder', $comment->agent_name);
        $this->assertNotNull($comment->token_id);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->actingAs($this->dev)
            ->getJson(route('api.projects.stories.comments.index', ['project' => $this->project->slug, 'story' => $story->slug]))
            ->assertOk()
            ->assertJsonPath('data.0.agent', 'Builder')
            ->assertJsonPath('data.0.author.id', $this->dev->id);
    }

    public function test_an_agent_work_package_comment_names_the_agent(): void
    {
        $sprint = Sprint::factory()->create(['project_id' => $this->project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id]);

        $this->asAgent('Reviewer')
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$sprint->slug}/work-packages/{$workPackage->id}/comments", ['body' => 'Takes a slug.'])
            ->assertCreated()
            ->assertJsonPath('data.agent', 'Reviewer');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->actingAs($this->dev)
            ->getJson(route('api.projects.sprints.work-packages.comments.index', ['project' => $this->project->slug, 'sprint' => $sprint->slug, 'workPackage' => $workPackage->id]))
            ->assertOk()
            ->assertJsonPath('data.0.agent', 'Reviewer');
    }

    public function test_a_persons_comment_names_no_agent(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);

        $this->actingAs($this->dev)
            ->postJson(route('api.projects.stories.comments.store', ['project' => $this->project->slug, 'story' => $story->slug]), ['body' => 'Mine.'])
            ->assertCreated()
            ->assertJsonPath('data.agent', null);

        $this->assertNull($story->comments()->sole()->token_id);
    }

    public function test_revoking_the_token_keeps_the_comment_and_its_agent(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);
        $this->asAgent('Builder')
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}/comments", ['body' => 'Done.'])
            ->assertCreated();

        PersonalAccessToken::query()->delete();

        $comment = $story->comments()->sole();
        $this->assertNull($comment->token_id);
        $this->assertSame('Builder', $comment->agent_name);
    }

    public function test_request_roadmap_and_milestone_comments_carry_the_agent(): void
    {
        $submission = Submission::factory()->create(['project_id' => $this->project->id]);
        $roadmap = Roadmap::factory()->for($this->project)->create();
        $milestone = Milestone::factory()->for($roadmap)->create();
        $agent = ['user_id' => $this->dev->id, 'agent_name' => 'Builder', 'body' => 'Noted.'];
        $submission->comments()->create($agent);
        $roadmap->comments()->create($agent);
        $milestone->comments()->create($agent);

        $this->actingAs($this->dev);
        $this->getJson(route('api.projects.submissions.comments.index', ['project' => $this->project->slug, 'submission' => $submission->id]))
            ->assertOk()->assertJsonPath('data.0.agent', 'Builder');
        $this->getJson(route('api.projects.roadmaps.comments.index', ['project' => $this->project->slug, 'roadmap' => $roadmap->id]))
            ->assertOk()->assertJsonPath('data.0.agent', 'Builder');
        $this->getJson(route('api.projects.milestones.comments.index', ['project' => $this->project->slug, 'milestone' => $milestone->id]))
            ->assertOk()->assertJsonPath('data.0.agent', 'Builder');
    }
}
