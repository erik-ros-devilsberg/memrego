<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The agent twin of a work package's details, comments and the project's module
 * tags: the same rules as the human surface, lean payloads.
 */
class WorkPackageDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function asAgent(User $user, Project $project): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($user, 'agent', [$project])->plainTextToken);
    }

    private function base(Project $project, Sprint $sprint): string
    {
        return "/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}/work-packages";
    }

    public function test_an_agent_writes_and_reads_the_details(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api']]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);

        $this->asAgent($dev, $project)->postJson($this->base($project, $sprint), [
            'title' => 'Endpoint',
            'description' => 'Why',
            'checklist' => [['text' => 'Test', 'done' => false]],
            'module' => 'api',
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Endpoint')
            ->assertJsonPath('data.description', 'Why')
            ->assertJsonPath('data.checklist.0.text', 'Test')
            ->assertJsonPath('data.module', 'api')
            ->assertJsonPath('data.comment_count', 0);
    }

    public function test_an_agent_marks_an_unassigned_work_package_done_by_naming_its_human(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id]);
        $url = $this->base($project, $sprint)."/{$workPackage->id}";

        $this->asAgent($dev, $project)->patchJson($url, ['status' => 'done'])->assertUnprocessable();
        $this->asAgent($dev, $project)->patchJson($url, ['status' => 'done', 'assignee_id' => $dev->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $dev->id);
    }

    public function test_an_agent_lists_and_adds_comments(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id]);
        $url = $this->base($project, $sprint)."/{$workPackage->id}/comments";

        $this->asAgent($dev, $project)->postJson($url, ['body' => 'Takes a slug'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Takes a slug')
            ->assertJsonPath('data.author.name', $dev->name);

        $this->asAgent($dev, $project)->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.can');
    }

    public function test_an_agent_reads_the_module_tags_and_its_product_owner_sets_them(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api']]);
        $url = "/api/agent/v1/projects/{$project->slug}/module-tags";

        $this->asAgent($this->member('developer', $project), $project)->getJson($url)
            ->assertOk()
            ->assertJsonPath('data', ['api']);
        $this->asAgent($this->member('developer', $project), $project)->putJson($url, ['items' => ['ui']])
            ->assertForbidden();
        $this->asAgent($this->member('product-owner', $project), $project)->putJson($url, ['items' => ['api', 'ui']])
            ->assertOk()
            ->assertJsonPath('data', ['api', 'ui']);
    }
}
