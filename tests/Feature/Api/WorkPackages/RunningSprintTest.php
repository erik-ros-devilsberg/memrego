<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Work is taken only from a running sprint: claiming, assigning someone and
 * starting a work package are refused (422) while the sprint is proposed, in
 * review, done or cancelled, for everyone, admins included, on both surfaces.
 * Shaping (creating and editing work packages) and giving work back stay open.
 */
class RunningSprintTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    /**
     * @return array<string, array{string}>
     */
    public static function notRunning(): array
    {
        return [
            'proposed' => [SprintStatus::PROPOSED],
            'review' => [SprintStatus::REVIEW],
            'done' => [SprintStatus::DONE],
            'cancelled' => [SprintStatus::CANCELLED],
        ];
    }

    private function sprintIn(Project $project, SprintStatus $status): Sprint
    {
        return Sprint::factory()->create(['project_id' => $project->id, 'status' => $status]);
    }

    private function assign(User $actor, Project $project, Sprint $sprint, WorkPackage $workPackage, ?int $userId)
    {
        return $this->actingAs($actor)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => $userId]);
    }

    private function start(User $actor, Project $project, Sprint $sprint, WorkPackage $workPackage)
    {
        return $this->actingAs($actor)
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['status' => WorkPackageStatus::IN_PROGRESS]);
    }

    #[DataProvider('notRunning')]
    public function test_a_developer_cannot_claim_outside_a_running_sprint(SprintStatus $status): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, $status);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($dev, $project, $sprint, $workPackage, $dev->id)
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertNull($workPackage->fresh()->assignee_id);
    }

    #[DataProvider('notRunning')]
    public function test_a_product_owner_and_an_admin_cannot_assign_outside_a_running_sprint(SprintStatus $status): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, $status);
        $owner = $this->member('product-owner', $project);
        $admin = $this->admin();
        $project->users()->attach($admin->id, ['role' => 'developer']);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($owner, $project, $sprint, $workPackage, $dev->id)->assertUnprocessable();
        $this->assign($admin, $project, $sprint, $workPackage, $admin->id)->assertUnprocessable();
        $this->assertNull($workPackage->fresh()->assignee_id);
    }

    #[DataProvider('notRunning')]
    public function test_nobody_starts_a_work_package_outside_a_running_sprint(SprintStatus $status): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, $status);
        $dev = $this->member('developer', $project);
        $owner = $this->member('product-owner', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);

        $this->start($dev, $project, $sprint, $workPackage)
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->start($owner, $project, $sprint, $workPackage)->assertUnprocessable();
        $this->start($this->admin(), $project, $sprint, $workPackage)->assertUnprocessable();
        $this->assertSame(WorkPackageStatus::OPEN, $workPackage->fresh()->status);
    }

    public function test_a_running_sprint_allows_claiming_and_starting(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, SprintStatus::IN_PROGRESS);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($dev, $project, $sprint, $workPackage, $dev->id)->assertOk();
        $this->start($dev, $project, $sprint, $workPackage)->assertOk()->assertJsonPath('data.status', WorkPackageStatus::IN_PROGRESS);
    }

    public function test_work_packages_are_created_edited_and_released_while_shaping(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, SprintStatus::PROPOSED);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $held = $this->workPackage($sprint, ['assignee_id' => $dev->id]);

        $this->actingAs($owner)
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), ['title' => 'Shape it'])
            ->assertCreated();
        $this->actingAs($owner)
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $held)), ['title' => 'Renamed'])
            ->assertOk();
        $this->assign($dev, $project, $sprint, $held, null)->assertOk()->assertJsonPath('data.assignee', null);
    }

    public function test_the_can_block_offers_neither_claim_nor_start_outside_a_running_sprint(): void
    {
        $project = Project::factory()->create();
        $proposed = $this->sprintIn($project, SprintStatus::PROPOSED);
        $running = $this->sprintIn($project, SprintStatus::IN_PROGRESS);
        $dev = $this->member('developer', $project);
        $this->workPackage($proposed, ['position' => 1]);
        $this->workPackage($proposed, ['position' => 2, 'assignee_id' => $dev->id]);
        $this->workPackage($running, ['position' => 1]);
        $this->workPackage($running, ['position' => 2, 'assignee_id' => $dev->id]);

        $can = fn (Sprint $sprint) => $this->actingAs($dev)
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertOk()->json('data.*.can');

        [$free, $mine] = $can($proposed);
        $this->assertFalse($free['claim']);
        $this->assertFalse($mine['start']);
        $this->assertTrue($mine['release']);

        [$free, $mine] = $can($running);
        $this->assertTrue($free['claim']);
        $this->assertTrue($mine['start']);
    }

    #[DataProvider('notRunning')]
    public function test_an_agent_cannot_claim_or_start_outside_a_running_sprint(SprintStatus $status): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprintIn($project, $status);
        $dev = $this->member('developer', $project);
        $free = $this->workPackage($sprint);
        $mine = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $token = $this->bearer($dev, $project);
        $base = "/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}/work-packages";

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("{$base}/{$free->id}/assignee", ['user_id' => $dev->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("{$base}/{$mine->id}", ['status' => WorkPackageStatus::IN_PROGRESS])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}
