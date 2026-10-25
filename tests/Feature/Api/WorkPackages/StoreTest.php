<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public static function writers(): array
    {
        return ['product-owner' => ['product-owner'], 'developer' => ['developer']];
    }

    public static function invalidPayloads(): array
    {
        return [
            'missing title' => [[]],
            'blank text' => [['title' => '   ']],
            'too long' => [['title' => str_repeat('a', 1001)]],
        ];
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();

        $this->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), ['title' => 'Do it'])
            ->assertUnauthorized();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->outsider())
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), ['title' => 'Do it'])
            ->assertNotFound();

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_stakeholder_gets_403(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), ['title' => 'Do it'])
            ->assertForbidden();

        $this->assertDatabaseCount('work_packages', 0);
    }

    #[DataProvider('writers')]
    public function test_writer_creates_an_open_unassigned_work_package_at_the_end(string $role): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $this->workPackage($sprint, ['position' => 1]);
        $this->workPackage($sprint, ['position' => 4]);

        $this->actingAs($this->member($role, $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), [
                'title' => '  Build it  ',
                // Status and assignee are not set on create.
                'status' => 'done',
                'assignee_id' => 1,
                'position' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Build it')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.position', 5);
    }

    public function test_first_work_package_gets_position_one(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), ['title' => 'First'])
            ->assertCreated()
            ->assertJsonPath('data.position', 1);
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_title_is_rejected(array $payload): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('title');
    }

    public function test_agent_token_is_rejected_on_the_human_surface(): void
    {
        $project = Project::factory()->create();
        $member = $this->member('developer', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($member, $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), ['title' => 'Do it'])
            ->assertForbidden();
    }
}
