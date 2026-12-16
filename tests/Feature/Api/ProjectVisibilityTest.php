<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A project someone may not see does not exist for them: every route under it
 * answers 404, whatever the method, on both surfaces. One check does it
 * (`project.visible`), ahead of any policy, validation or archived refusal.
 */
class ProjectVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function outsider(): User
    {
        return User::factory()->create(['is_admin' => false]);
    }

    public function test_a_non_member_editing_a_project_gets_404(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->outsider())->patchJson("/api/projects/{$project->slug}", ['name' => 'Mine'])->assertNotFound();

        $this->assertNotSame('Mine', $project->fresh()?->name);
    }

    public function test_a_non_member_gets_404_before_validation(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->for($project)->create();

        // A body that would fail validation still reads as a missing project.
        $this->actingAs($this->outsider())->postJson("/api/projects/{$project->slug}/sprints", [])->assertNotFound();
        $this->actingAs($this->outsider())->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", ['status' => 'banana'])->assertNotFound();
    }

    public function test_a_non_member_writing_to_an_archived_project_gets_404_not_403(): void
    {
        $project = Project::factory()->create(['status' => 'archived']);
        $story = UserStory::factory()->for($project)->create();

        $this->actingAs($this->outsider())->patchJson("/api/projects/{$project->slug}/stories/{$story->slug}", ['title' => 'x'])->assertNotFound();
    }

    public function test_an_agent_whose_human_left_the_project_gets_404(): void
    {
        $project = Project::factory()->create();
        $human = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($human->id, ['role' => 'developer']);
        $token = AgentToken::mint($human, 'agent', [$project])->plainTextToken;
        $project->users()->detach($human->id);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories")->assertNotFound();
    }

    public function test_a_member_still_reaches_the_project(): void
    {
        $project = Project::factory()->create();
        $member = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($member->id, ['role' => 'stakeholder']);

        $this->actingAs($member)->getJson("/api/projects/{$project->slug}")->assertOk();
    }

    public function test_no_controller_checks_project_visibility_itself(): void
    {
        $copies = collect(File::allFiles(app_path('Http')))
            ->filter(fn ($file) => str_contains($file->getContents(), 'function guardProjectVisible'))
            ->map(fn ($file) => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $copies);
    }
}
