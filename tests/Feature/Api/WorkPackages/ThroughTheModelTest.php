<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Nothing writes work packages past the model: claiming, releasing and the
 * cleanup when a member leaves save each work package, so each change is
 * listed in the call's one notification.
 */
class ThroughTheModelTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    /** What a member is told, as [type, id] pairs, failing unless it is exactly one notification. */
    private function told(User $recipient): array
    {
        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$recipient->id}"))
            ->values();
        $this->assertCount(1, $received);

        return array_map(fn ($c) => [$c['type'], $c['id']], $received[0]->broadcastWith()['changes']);
    }

    public function test_a_claim_is_listed_in_the_calls_notification(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($dev)
            ->putJson(route('api.projects.sprints.work-packages.assign', $this->params($project, $sprint, $workPackage)), ['user_id' => $dev->id])
            ->assertOk();

        $this->assertSame($dev->id, $workPackage->fresh()->assignee_id);
        $this->assertSame([['work_package', $workPackage->id]], $this->told($owner));
    }

    public function test_removing_a_member_lists_every_work_package_it_released_in_one_notification(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $open = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::OPEN]);
        $working = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::DONE]);
        Event::fake([ProjectChanged::class]);

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.members.destroy', ['project' => $project->slug, 'user' => $dev->id]))
            ->assertNoContent();

        $told = $this->told($owner);
        $this->assertEqualsCanonicalizing([['work_package', $open->id], ['work_package', $working->id]], $told);
    }

    public function test_deleting_a_user_reopens_and_unassigns_their_work_packages_through_the_model(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $working = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $done = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::DONE]);
        Event::fake([ProjectChanged::class]);

        $dev->delete();

        $this->assertSame(WorkPackageStatus::OPEN, $working->fresh()->status);
        $this->assertNull($working->fresh()->assignee_id);
        $this->assertSame(WorkPackageStatus::DONE, $done->fresh()->status);
        $this->assertNull($done->fresh()->assignee_id);
        // Outside a request each save is sent on its own: both work packages were saved.
        $sent = Event::dispatched(ProjectChanged::class)
            ->flatMap(fn ($call) => $call[0]->broadcastWith()['changes'])
            ->where('type', 'work_package')
            ->pluck('id')
            ->unique()
            ->values()
            ->all();
        $this->assertEqualsCanonicalizing([$working->id, $done->id], $sent);
    }

    public function test_no_mass_update_or_delete_of_work_packages_remains_in_the_app(): void
    {
        // A query-builder write skips model events: no hooks, nothing recorded.
        // The chain stops at a call that loads models (->get()->each(...)
        // saving each one is fine).
        $massWrite = '/(WorkPackage|static|self)::(where|whereIn|whereKey|query)\b(?:(?!->(?:get|each|first|find|pluck|cursor|lazy|chunk)\w*\()[^;])*->(update|delete|increment|decrement)\(/s';
        $relationWrite = '/->workPackages\(\)(?:(?!->(?:get|each|first|find|pluck|cursor|lazy|chunk|create)\w*\()[^;])*->(update|delete|increment|decrement)\(/s';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if ($file->getFilename() === 'WorkPackage.php' || str_contains($source, 'WorkPackage::')) {
                $this->assertDoesNotMatchRegularExpression(
                    $file->getFilename() === 'WorkPackage.php' ? $massWrite : str_replace('|static|self', '', $massWrite),
                    $source,
                    $file->getPathname(),
                );
            }
            $this->assertDoesNotMatchRegularExpression($relationWrite, $source, $file->getPathname());
        }
    }
}
