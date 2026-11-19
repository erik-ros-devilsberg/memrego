<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Actions\WorkPackages\ClaimWorkPackage;
use App\Actions\WorkPackages\FinishWorkPackage;
use App\Actions\WorkPackages\ReleaseWorkPackage;
use App\Actions\WorkPackages\StartWorkPackage;
use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\SprintStatus;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The work-package moves are actions both surfaces call: each owns its guard,
 * its write and its one notification. The endpoints' own tests (Assign,
 * Update, RunningSprint) cover who may call them.
 */
class TransitionActionsTest extends TestCase
{
    use RefreshDatabase, WorkPackageHelpers;

    public function test_claiming_assigns_resets_to_open_and_tells_it(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);
        $workPackage = $this->workPackage($this->sprint($project), ['status' => WorkPackageStatus::IN_PROGRESS, 'assignee_id' => $this->member('developer', $project)->id]);
        Event::fake([ProjectChanged::class]);

        $claimed = app(ClaimWorkPackage::class)->handle($workPackage, $developer);

        $this->assertSame($developer->id, $claimed->assignee_id);
        $this->assertSame(WorkPackageStatus::OPEN, $claimed->status);
        Event::assertDispatchedTimes(ProjectChanged::class, 1);
    }

    public function test_claiming_is_only_from_a_running_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $sprint->update(['status' => SprintStatus::REVIEW]);
        $workPackage = $this->workPackage($sprint);

        $this->expectException(ValidationException::class);
        app(ClaimWorkPackage::class)->handle($workPackage, $this->member('developer', $project));
    }

    public function test_claiming_needs_someone_who_can_hold_work(): void
    {
        $project = Project::factory()->create();
        $workPackage = $this->workPackage($this->sprint($project));

        $this->expectException(ValidationException::class);
        app(ClaimWorkPackage::class)->handle($workPackage, $this->member('stakeholder', $project));
    }

    public function test_a_claim_against_a_stale_assignee_is_a_conflict(): void
    {
        $project = Project::factory()->create();
        $workPackage = $this->workPackage($this->sprint($project));
        // Someone else claimed it after this copy was read.
        $workPackage->newQuery()->whereKey($workPackage->id)->first()?->update(['assignee_id' => $this->member('developer', $project)->id]);

        try {
            app(ClaimWorkPackage::class)->handle($workPackage, $this->member('developer', $project));
            $this->fail('No conflict.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_releasing_unassigns_and_resets_to_open_but_never_a_done_one(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $developer = $this->member('developer', $project);
        $started = $this->workPackage($sprint, ['status' => WorkPackageStatus::IN_PROGRESS, 'assignee_id' => $developer->id]);
        $done = $this->workPackage($sprint, ['status' => WorkPackageStatus::DONE, 'assignee_id' => $developer->id]);

        $released = app(ReleaseWorkPackage::class)->handle($started);
        $this->assertNull($released->assignee_id);
        $this->assertSame(WorkPackageStatus::OPEN, $released->status);

        $this->expectException(ValidationException::class);
        app(ReleaseWorkPackage::class)->handle($done);
    }

    public function test_starting_needs_an_assignee_and_a_running_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $unassigned = $this->workPackage($sprint);

        try {
            app(StartWorkPackage::class)->handle($unassigned);
            $this->fail('Started an unassigned work package.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $assigned = $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);
        $sprint->update(['status' => SprintStatus::PROPOSED]);
        $this->expectException(ValidationException::class);
        app(StartWorkPackage::class)->handle($assigned->setRelation('sprint', $sprint));
    }

    public function test_finishing_names_who_did_it(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        try {
            app(FinishWorkPackage::class)->handle($this->workPackage($sprint));
            $this->fail('Finished a work package nobody did.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assignee_id', $e->errors());
        }

        $assigned = $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);
        app(FinishWorkPackage::class)->handle($assigned);
        $this->assertSame(WorkPackageStatus::DONE, $assigned->fresh()?->status);
    }
}
