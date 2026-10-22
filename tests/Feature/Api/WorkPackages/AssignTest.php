<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PUT …/work-packages/{workPackage}/assignee { user_id | null }. Product-owner assigns anyone;
 * a developer claims an unassigned work package or hands over / releases their own.
 * Any change of assignee resets the work package to `open`.
 */
class AssignTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    private function assign(User $actor, Project $project, $sprint, $workPackage, ?int $userId)
    {
        return $this->actingAs($actor)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => $userId]);
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $this->workPackage($sprint))), ['user_id' => null])
            ->assertUnauthorized();
    }

    public function test_product_owner_assigns_reassigns_and_unassigns(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($owner, $project, $sprint, $workPackage, $a->id)->assertOk()->assertJsonPath('data.assignee.id', $a->id);
        $this->assign($owner, $project, $sprint, $workPackage, $owner->id)->assertOk()->assertJsonPath('data.assignee.id', $owner->id);
        $this->assign($owner, $project, $sprint, $workPackage, null)->assertOk()->assertJsonPath('data.assignee', null);
    }

    public function test_developer_claims_an_unassigned_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($dev, $project, $sprint, $workPackage, $dev->id)->assertOk()->assertJsonPath('data.assignee.id', $dev->id);
    }

    public function test_developer_cannot_assign_an_unassigned_work_package_to_someone_else(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->assign($dev, $project, $sprint, $workPackage, $other->id)->assertForbidden();
        $this->assertNull($workPackage->fresh()->assignee_id);
    }

    public function test_developer_hands_over_and_releases_their_own_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $handOver = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $release = $this->workPackage($sprint, ['assignee_id' => $dev->id]);

        $this->assign($dev, $project, $sprint, $handOver, $other->id)->assertOk()->assertJsonPath('data.assignee.id', $other->id);
        $this->assign($dev, $project, $sprint, $release, null)->assertOk()->assertJsonPath('data.assignee', null);
    }

    public function test_developer_cannot_take_someone_elses_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $holder = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $holder->id]);

        $this->assign($dev, $project, $sprint, $workPackage, $dev->id)->assertForbidden();
        $this->assign($dev, $project, $sprint, $workPackage, null)->assertForbidden();
        $this->assertSame($holder->id, $workPackage->fresh()->assignee_id);
    }

    public function test_stakeholder_cannot_assign(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $stakeholder = $this->member('stakeholder', $project);

        $this->assign($stakeholder, $project, $sprint, $this->workPackage($sprint), $stakeholder->id)->assertForbidden();
    }

    public function test_assignee_must_be_a_developer_or_product_owner_of_the_project(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $workPackage = $this->workPackage($sprint);
        $foreignDev = User::factory()->create();
        Project::factory()->create()->users()->attach($foreignDev->id, ['role' => 'developer']);

        foreach ([$this->member('stakeholder', $project)->id, $foreignDev->id, $this->admin()->id, 999999] as $userId) {
            $this->assign($owner, $project, $sprint, $workPackage, $userId)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user_id');
        }

        $this->assertNull($workPackage->fresh()->assignee_id);
    }

    public function test_an_admin_without_a_project_role_is_told_to_take_one(): void
    {
        // Admins bypass other checks, but holding work needs a role on the project.
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $admin = $this->admin();
        $workPackage = $this->workPackage($sprint);

        $this->assign($admin, $project, $sprint, $workPackage, $admin->id)
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', 'Only a developer or product-owner of this project can be assigned. An admin needs one of those roles on the project too.');

        $project->users()->attach($admin->id, ['role' => 'product-owner']);
        $this->assign($admin, $project, $sprint, $workPackage, $admin->id)->assertOk();
    }

    public function test_developer_handing_over_to_a_stakeholder_is_422(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);

        $this->assign($dev, $project, $sprint, $workPackage, $this->member('stakeholder', $project)->id)
            ->assertUnprocessable();
        $this->assertSame($dev->id, $workPackage->fresh()->assignee_id);
    }

    public function test_changing_the_assignee_resets_the_work_package_to_open(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $b = $this->member('developer', $project);
        $inProgress = $this->workPackage($sprint, ['assignee_id' => $a->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $done = $this->workPackage($sprint, ['assignee_id' => $a->id, 'status' => WorkPackageStatus::DONE]);

        $this->assign($owner, $project, $sprint, $inProgress, $b->id)->assertOk()->assertJsonPath('data.status', 'open');
        $this->assign($owner, $project, $sprint, $done, null)->assertOk()->assertJsonPath('data.status', 'open');
    }

    public function test_reassigning_to_the_same_person_keeps_the_status(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        // A repeated claim is a no-op, not a reset.
        $this->assign($dev, $project, $sprint, $workPackage, $dev->id)->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_user_id_must_be_present_even_when_null(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $this->workPackage($sprint))), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $outsider = $this->outsider();

        $this->assign($outsider, $project, $sprint, $this->workPackage($sprint), $outsider->id)->assertNotFound();
    }

    public function test_agent_token_is_rejected_on_the_human_surface(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($dev, $project))
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $this->workPackage($sprint))), ['user_id' => $dev->id])
            ->assertForbidden();
    }

    /**
     * Stand in for a concurrent request: as soon as this request has loaded the
     * work package, someone else's write lands in the database behind its back.
     */
    private function concurrentlyAssign(WorkPackage $workPackage, ?int $userId): void
    {
        $fired = false;
        WorkPackage::retrieved(function (WorkPackage $loaded) use ($workPackage, $userId, &$fired) {
            if (! $fired && $loaded->id === $workPackage->id) {
                $fired = true;
                DB::table('work_packages')->where('id', $workPackage->id)->update(['assignee_id' => $userId]);
            }
        });
    }

    public function test_losing_a_claim_race_is_409_and_the_winner_keeps_the_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $winner = $this->member('developer', $project);
        $loser = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);

        $this->concurrentlyAssign($workPackage, $winner->id);

        $this->assign($loser, $project, $sprint, $workPackage, $loser->id)
            ->assertStatus(409);
        $this->assertSame($winner->id, $workPackage->fresh()->assignee_id);
    }

    public function test_a_handover_that_races_a_reassignment_is_409(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $a = $this->member('developer', $project);
        $b = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $a->id]);

        // The owner hands A's work package to B while, concurrently, it was released.
        $this->concurrentlyAssign($workPackage, null);

        $this->assign($owner, $project, $sprint, $workPackage, $b->id)->assertStatus(409);
        $this->assertNull($workPackage->fresh()->assignee_id);
    }
}
