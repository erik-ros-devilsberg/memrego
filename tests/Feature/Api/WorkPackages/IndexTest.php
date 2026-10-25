<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    // A stakeholder reads no work package (403, StakeholderSprintAccessTest).
    public static function teamRoles(): array
    {
        return ['product-owner' => ['product-owner'], 'developer' => ['developer']];
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $this->sprint($project))))
            ->assertUnauthorized();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->outsider())
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $this->sprint($project))))
            ->assertNotFound();
    }

    public function test_agent_token_is_rejected_on_the_human_surface(): void
    {
        $project = Project::factory()->create();
        $member = $this->member('developer', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($member, $project))
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $this->sprint($project))))
            ->assertForbidden();
    }

    public function test_sprint_from_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $member = $this->member('developer', $project);
        $foreignSprint = $this->sprint(Project::factory()->create());

        $this->actingAs($member)
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $foreignSprint)))
            ->assertNotFound();
    }

    #[DataProvider('teamRoles')]
    public function test_every_team_member_lists_work_packages_in_position_order(string $role): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $second = $this->workPackage($sprint, ['position' => 2, 'title' => 'Second']);
        $first = $this->workPackage($sprint, ['position' => 1, 'title' => 'First', 'assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $this->workPackage($this->sprint($project), ['title' => 'Other sprint']);

        $this->actingAs($this->member($role, $project))
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.title', 'First')
            ->assertJsonPath('data.0.status', 'in_progress')
            ->assertJsonPath('data.0.position', 1)
            ->assertJsonPath('data.0.assignee.id', $dev->id)
            ->assertJsonPath('data.0.assignee.name', $dev->name)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.1.assignee', null);
    }

    public function test_can_block_reflects_the_viewer(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $this->workPackage($sprint, ['position' => 1, 'assignee_id' => $dev->id]);
        $this->workPackage($sprint, ['position' => 2]);

        $this->actingAs($dev)
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertOk()
            ->assertJsonPath('data.0.can.update', true)
            ->assertJsonPath('data.0.can.delete', false)
            ->assertJsonPath('data.0.can.change_status', true)
            ->assertJsonPath('data.1.can.change_status', false);
    }

    public function test_can_block_says_who_may_claim_or_release(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $this->workPackage($sprint, ['position' => 1, 'assignee_id' => $dev->id]);
        $this->workPackage($sprint, ['position' => 2]);
        $this->workPackage($sprint, ['position' => 3, 'assignee_id' => $other->id]);

        $this->actingAs($dev)
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertJsonPath('data.0.can.claim', false)
            ->assertJsonPath('data.0.can.release', true)
            ->assertJsonPath('data.1.can.claim', true)
            ->assertJsonPath('data.1.can.release', false)
            ->assertJsonPath('data.2.can.claim', false)
            ->assertJsonPath('data.2.can.release', false);
    }

    public function test_a_done_work_package_offers_no_release(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $this->workPackage($sprint, ['position' => 1, 'assignee_id' => $dev->id, 'status' => 'done']);

        $this->actingAs($dev)
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertJsonPath('data.0.can.release', false);
    }

    public function test_meta_says_whether_the_viewer_may_add_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        foreach (['product-owner' => true, 'developer' => true] as $role => $canCreate) {
            $this->actingAs($this->member($role, $project))
                ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
                ->assertJsonPath('meta.can_create', $canCreate);
        }
    }
}
