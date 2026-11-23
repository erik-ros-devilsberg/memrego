<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Every work package write answers the work package row and its sprint row,
 * whose work package counts moved. The sprint itself did not change: the
 * call's notification lists the work package only.
 */
class SprintRowTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    private Project $project;

    private Sprint $sprintModel;

    private User $developer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->sprintModel = $this->sprint($this->project);
        $this->developer = $this->member('developer', $this->project);
    }

    private function route(string $name, ?int $workPackage = null): string
    {
        return route("api.projects.sprints.work-packages.{$name}", array_filter([
            'project' => $this->project->slug,
            'sprint' => $this->sprintModel->slug,
            'workPackage' => $workPackage,
        ]));
    }

    /** What the other member (the product owner) is told, as [type, id] pairs. */
    private function told(User $recipient): array
    {
        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$recipient->id}"))
            ->values();
        $this->assertCount(1, $received);

        return array_map(fn ($c) => [$c['type'], $c['id']], $received[0]->broadcastWith()['changes']);
    }

    public function test_creating_answers_the_work_package_and_the_sprint_with_its_new_count(): void
    {
        $this->actingAs($this->developer)->postJson($this->route('store'), ['title' => 'Build it'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Build it')
            ->assertJsonPath('sprint.id', $this->sprintModel->id)
            ->assertJsonPath('sprint.work_packages_count', 1)
            ->assertJsonPath('sprint.work_packages_done_count', 0);
    }

    public function test_finishing_answers_the_sprint_with_its_done_count(): void
    {
        $workPackage = $this->workPackage($this->sprintModel, ['assignee_id' => $this->developer->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        $this->actingAs($this->developer)->patchJson($this->route('update', $workPackage->id), ['status' => WorkPackageStatus::DONE])
            ->assertOk()
            ->assertJsonPath('data.status', WorkPackageStatus::DONE)
            ->assertJsonPath('sprint.work_packages_done_count', 1);
    }

    public function test_claiming_answers_the_work_package_and_its_sprint(): void
    {
        $workPackage = $this->workPackage($this->sprintModel);

        $this->actingAs($this->developer)->putJson($this->route('assign', $workPackage->id), ['user_id' => $this->developer->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->developer->id)
            ->assertJsonPath('sprint.id', $this->sprintModel->id);
    }

    public function test_deleting_answers_the_sprint_with_its_new_count(): void
    {
        $workPackage = $this->workPackage($this->sprintModel);
        $owner = $this->member('product-owner', $this->project);

        $this->actingAs($owner)->deleteJson($this->route('destroy', $workPackage->id))
            ->assertOk()
            ->assertJsonMissingPath('data')
            ->assertJsonPath('sprint.work_packages_count', 0);
    }

    public function test_a_work_package_change_lists_only_the_work_package(): void
    {
        $owner = $this->member('product-owner', $this->project);
        $workPackage = $this->workPackage($this->sprintModel);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($this->developer)->patchJson($this->route('update', $workPackage->id), ['title' => 'Sharper'])->assertOk();

        $this->assertSame([['work_package', $workPackage->id]], $this->told($owner));
    }

    public function test_deleting_a_work_package_lists_only_the_work_package(): void
    {
        $owner = $this->member('product-owner', $this->project);
        $workPackage = $this->workPackage($this->sprintModel);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($owner)->deleteJson($this->route('destroy', $workPackage->id))->assertOk();

        $this->assertSame([['work_package', $workPackage->id]], $this->told($this->developer));
    }

    public function test_an_agent_write_keeps_its_own_shape_and_lists_only_the_work_package(): void
    {
        $workPackage = $this->workPackage($this->sprintModel);
        $owner = $this->member('product-owner', $this->project);
        Event::fake([ProjectChanged::class]);

        $this->withToken($this->bearer($this->developer, $this->project))
            ->patchJson("/api/agent/v1/projects/{$this->project->slug}/sprints/{$this->sprintModel->slug}/work-packages/{$workPackage->id}", ['title' => 'Agent edit'])
            ->assertOk()
            ->assertJsonMissingPath('sprint');

        $this->assertSame([['work_package', $workPackage->id]], $this->told($owner));
    }
}
