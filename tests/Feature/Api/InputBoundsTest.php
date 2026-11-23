<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Free text is bounded on both surfaces: one character past the limit is a
 * 422 on the field. (TextFieldsAreBoundedTest checks every rule has a bound.)
 */
class InputBoundsTest extends TestCase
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

    public function test_a_project_description_past_20000_characters_is_refused(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.update', $this->project), ['description' => str_repeat('a', 20001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');

        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.update', $this->project), ['description' => str_repeat('a', 20000)])
            ->assertOk();
    }

    public function test_a_request_body_past_the_limit_is_refused_in_the_dashboard(): void
    {
        $this->actingAs($this->owner)
            ->postJson("/api/projects/{$this->project->slug}/submissions", [
                'type' => 'bug', 'title' => 'Long', 'body' => str_repeat('a', 20001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    public function test_a_story_description_past_the_limit_is_refused_for_an_agent(): void
    {
        $this->agent()
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/stories", [
                'slug' => '1-long', 'title' => 'Long', 'description' => str_repeat('a', 20001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');
    }

    public function test_a_sprint_goal_past_2000_characters_is_refused_for_an_agent(): void
    {
        $this->agent()
            ->postJson("/api/agent/v1/projects/{$this->project->slug}/sprints", [
                'slug' => 'long', 'name' => 'Long', 'start_date' => '2026-11-23', 'end_date' => '2026-11-24',
                'goal' => str_repeat('a', 2001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('goal');
    }
}
