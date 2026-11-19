<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintIndexSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function member(Project $project, string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_rows_carry_work_package_counts_and_who_closed_it(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member($project, 'product-owner');
        $sprint = Sprint::factory()->for($project)->create([
            'status' => SprintStatus::DONE,
            'closed_by' => $owner->id,
            'closed_at' => now(),
        ]);
        WorkPackage::factory()->for($sprint)->count(2)->create(['status' => WorkPackageStatus::DONE]);
        WorkPackage::factory()->for($sprint)->create(['status' => WorkPackageStatus::IN_PROGRESS]);
        WorkPackage::factory()->for($sprint)->create();

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertOk()
            ->assertJsonPath('data.0.work_packages_count', 4)
            ->assertJsonPath('data.0.work_packages_done_count', 2)
            ->assertJsonPath('data.0.work_packages_in_progress_count', 1)
            ->assertJsonPath('data.0.closed_by_name', $owner->name);
    }

    public function test_rows_say_whether_the_viewer_may_approve_and_close(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->for($project)->create(['status' => SprintStatus::PROPOSED]);

        $this->actingAs($this->member($project, 'product-owner'))->getJson("/api/projects/{$project->slug}/sprints")
            ->assertJsonPath('data.0.can', ['update' => true, 'approve' => true, 'close' => true, 'cancel' => true]);

        $this->actingAs($this->member($project, 'developer'))->getJson("/api/projects/{$project->slug}/sprints")
            ->assertJsonPath('data.0.can', ['update' => true, 'approve' => false, 'close' => false, 'cancel' => false]);
    }

    public function test_show_carries_the_same_summary_fields(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member($project, 'product-owner');
        $sprint = Sprint::factory()->for($project)->create(['status' => SprintStatus::IN_PROGRESS, 'shaped_by' => $owner->id]);
        WorkPackage::factory()->for($sprint)->create(['status' => WorkPackageStatus::DONE]);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}")
            ->assertOk()
            ->assertJsonPath('data.work_packages_count', 1)
            ->assertJsonPath('data.work_packages_done_count', 1)
            ->assertJsonPath('data.shaped_by_name', $owner->name)
            ->assertJsonPath('data.can.approve', true);
    }
}
