<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A story named by slug (`stories.*` on a sprint, `story` on a work package)
 * must exist in the project, checked with the request: an unknown slug, or one
 * from another project, is a 422 on that field, never silently skipped.
 */
class StoryReferencesTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
    }

    private function agent()
    {
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_a_sprint_refuses_a_story_that_does_not_exist(): void
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::PROPOSED]);

        $this->actingAs($this->owner)
            ->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => ['no-such-story']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stories.0');
    }

    public function test_a_sprint_refuses_a_story_of_another_project(): void
    {
        $elsewhere = UserStory::factory()->for(Project::factory())->create(['status' => 'ready']);

        $this->agent()
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/sprints", [
                'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-23', 'end_date' => '2026-11-24',
                'stories' => [$elsewhere->slug],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stories.0');
    }

    public function test_a_work_package_refuses_a_story_outside_its_sprint(): void
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $outside = UserStory::factory()->for($this->project)->create();

        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/work-packages", [
                'title' => 'Do it', 'story' => $outside->slug,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['story' => "{$outside->slug} is not a story of this sprint."]);
    }
}
