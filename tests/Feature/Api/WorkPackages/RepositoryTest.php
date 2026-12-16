<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\Repository;
use App\Models\Sprint;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A work package names the repository it is built in, by name, on both surfaces:
 * the project's only one by default, a choice among several, none while the
 * project has none.
 */
class RepositoryTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Sprint $sprint;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->sprint = Sprint::factory()->create(['project_id' => $this->project->id]);
        $this->owner = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    /** @return array<string, array{string}> */
    public static function surfaces(): array
    {
        return ['human' => ['human'], 'agent' => ['agent']];
    }

    /** @param array<string, mixed> $body */
    private function create(string $surface, array $body): TestResponse
    {
        return $surface === 'human'
            ? $this->actingAs($this->owner)->postJson(route('api.projects.sprints.work-packages.store', [$this->project, $this->sprint]), $body)
            : $this->asAgent()->postJson($this->agentUrl(), $body);
    }

    /** @param array<string, mixed> $body */
    private function edit(string $surface, WorkPackage $workPackage, array $body): TestResponse
    {
        return $surface === 'human'
            ? $this->actingAs($this->owner)->patchJson(route('api.projects.sprints.work-packages.update', [$this->project, $this->sprint, $workPackage]), $body)
            : $this->asAgent()->patchJson($this->agentUrl()."/{$workPackage->id}", $body);
    }

    private function asAgent(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken);
    }

    private function agentUrl(): string
    {
        return "/api/agent/v1/projects/{$this->project->slug}/sprints/{$this->sprint->slug}/work-packages";
    }

    private function repository(string $name): Repository
    {
        return Repository::factory()->for($this->project)->create(['name' => $name]);
    }

    #[DataProvider('surfaces')]
    public function test_a_project_without_repositories_needs_none(string $surface): void
    {
        $this->create($surface, ['title' => 'Work'])->assertCreated()->assertJsonPath('data.repository', null);
        $this->create($surface, ['title' => 'Work', 'repository' => 'api'])
            ->assertUnprocessable()->assertJsonValidationErrors('repository');
    }

    #[DataProvider('surfaces')]
    public function test_the_only_repository_is_the_default(string $surface): void
    {
        $api = $this->repository('api');

        $this->create($surface, ['title' => 'Work'])->assertCreated()->assertJsonPath('data.repository', 'api');
        $this->assertSame($api->id, WorkPackage::firstOrFail()->repository_id);
    }

    #[DataProvider('surfaces')]
    public function test_among_several_the_repository_must_be_named(string $surface): void
    {
        $this->repository('api');
        $web = $this->repository('web');

        $this->create($surface, ['title' => 'Work'])
            ->assertUnprocessable()->assertJsonValidationErrors('repository');
        $this->create($surface, ['title' => 'Work', 'repository' => 'web'])
            ->assertCreated()->assertJsonPath('data.repository', 'web');
        $this->assertSame($web->id, WorkPackage::firstOrFail()->repository_id);
    }

    #[DataProvider('surfaces')]
    public function test_a_repository_of_another_project_is_refused(string $surface): void
    {
        $this->repository('api');
        Repository::factory()->create(['name' => 'elsewhere']);

        $this->create($surface, ['title' => 'Work', 'repository' => 'elsewhere'])
            ->assertUnprocessable()->assertJsonValidationErrors('repository');
    }

    #[DataProvider('surfaces')]
    public function test_an_edit_moves_it_to_another_repository_but_not_to_none(string $surface): void
    {
        $api = $this->repository('api');
        $web = $this->repository('web');
        $workPackage = WorkPackage::factory()->for($this->sprint)->create(['repository_id' => $api->id]);

        $this->edit($surface, $workPackage, ['repository' => 'web'])->assertOk()->assertJsonPath('data.repository', 'web');
        $this->assertSame($web->id, $workPackage->fresh()->repository_id);

        $this->edit($surface, $workPackage, ['repository' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('repository');
    }

    #[DataProvider('surfaces')]
    public function test_an_edit_that_does_not_name_it_leaves_it(string $surface): void
    {
        $api = $this->repository('api');
        $this->repository('web');
        $workPackage = WorkPackage::factory()->for($this->sprint)->create(['repository_id' => $api->id]);

        $this->edit($surface, $workPackage, ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.repository', 'api');
    }

    public function test_every_read_names_it(): void
    {
        $workPackage = WorkPackage::factory()->for($this->sprint)->create(['repository_id' => $this->repository('api')->id]);

        $this->actingAs($this->owner)->getJson(route('api.projects.sprints.work-packages.index', [$this->project, $this->sprint]))
            ->assertOk()->assertJsonPath('data.0.repository', 'api');

        $project = "/api/agent/v1/projects/{$this->project->slug}";
        $this->asAgent()->getJson("{$project}/work-packages")->assertOk()->assertJsonPath('data.0.repository', 'api');
        $this->asAgent()->getJson("{$project}/sprints/{$this->sprint->slug}/work-packages/{$workPackage->id}")
            ->assertOk()->assertJsonPath('data.repository', 'api');
        $this->asAgent()->getJson("{$project}/sprints/{$this->sprint->slug}")
            ->assertOk()->assertJsonPath('data.work_packages.0.repository', 'api');
    }

    public function test_stories_and_sprints_carry_no_repository(): void
    {
        $this->repository('api');
        $story = UserStory::factory()->create(['project_id' => $this->project->id]);

        $project = "/api/agent/v1/projects/{$this->project->slug}";
        $this->assertArrayNotHasKey('repository', $this->asAgent()->getJson("{$project}/stories/{$story->slug}")->assertOk()->json('data'));
        $this->assertArrayNotHasKey('repository', $this->asAgent()->getJson("{$project}/sprints/{$this->sprint->slug}")->assertOk()->json('data'));
    }
}
