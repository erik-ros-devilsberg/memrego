<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A story's acceptance criteria are an ordered list of strings on both
 * surfaces. Text is still accepted for older clients and split one line per
 * item, list markers dropped.
 */
class AcceptanceCriteriaTest extends TestCase
{
    use RefreshDatabase;

    private function owner(Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => 'product-owner']);

        return $user;
    }

    private function asAgent(Project $project): self
    {
        $token = AgentToken::mint($this->owner($project), 'agent', [$project])->plainTextToken;

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_a_story_is_created_with_a_list(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->owner($project))
            ->postJson(route('projects.stories.store', $project), [
                'slug' => '01-first', 'title' => 'First', 'acceptance_criteria' => ['Works', 'Is fast'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.acceptance_criteria', ['Works', 'Is fast']);
    }

    public function test_a_story_created_without_criteria_has_an_empty_list(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->owner($project))
            ->postJson(route('projects.stories.store', $project), ['slug' => '01-first', 'title' => 'First'])
            ->assertCreated()
            ->assertJsonPath('data.acceptance_criteria', []);
    }

    public function test_text_is_split_one_line_per_item(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->owner($project))
            ->postJson(route('projects.stories.store', $project), [
                'slug' => '01-first', 'title' => 'First', 'acceptance_criteria' => "- Works\n\n* Is fast\n1. Is tested",
            ])
            ->assertCreated()
            ->assertJsonPath('data.acceptance_criteria', ['Works', 'Is fast', 'Is tested']);
    }

    public function test_an_update_replaces_the_list_and_null_clears_it(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'acceptance_criteria' => ['Old']]);
        $owner = $this->owner($project);
        $url = route('projects.stories.update', [$project, $story]);

        $this->actingAs($owner)->patchJson($url, ['acceptance_criteria' => ['New', 'Newer']])
            ->assertOk()
            ->assertJsonPath('data.acceptance_criteria', ['New', 'Newer']);
        $this->actingAs($owner)->patchJson($url, ['acceptance_criteria' => null])
            ->assertOk()
            ->assertJsonPath('data.acceptance_criteria', []);
    }

    public function test_an_update_without_criteria_keeps_them(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'acceptance_criteria' => ['Kept']]);

        $this->actingAs($this->owner($project))
            ->patchJson(route('projects.stories.update', [$project, $story]), ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.acceptance_criteria', ['Kept']);
    }

    public function test_items_must_be_non_empty_strings(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project);
        $url = route('projects.stories.store', $project);

        $this->actingAs($owner)->postJson($url, ['slug' => 'a', 'title' => 'A', 'acceptance_criteria' => ['']])
            ->assertStatus(422)->assertJsonValidationErrors('acceptance_criteria.0');
        $this->actingAs($owner)->postJson($url, ['slug' => 'a', 'title' => 'A', 'acceptance_criteria' => [['text' => 'x']]])
            ->assertStatus(422)->assertJsonValidationErrors('acceptance_criteria.0');
        $this->actingAs($owner)->postJson($url, ['slug' => 'a', 'title' => 'A', 'acceptance_criteria' => [str_repeat('x', 501)]])
            ->assertStatus(422)->assertJsonValidationErrors('acceptance_criteria.0');
    }

    public function test_the_agent_creates_with_a_list_and_reads_it_back(): void
    {
        $project = Project::factory()->create();
        $agent = $this->asAgent($project);

        $agent->postJson("/api/agent/v1/projects/{$project->slug}/stories", [
            'slug' => '01-first', 'title' => 'First', 'acceptance_criteria' => ['Works'],
        ])->assertCreated()->assertJsonPath('data.acceptance_criteria', ['Works']);

        $agent->getJson("/api/agent/v1/projects/{$project->slug}/stories/01-first")
            ->assertOk()
            ->assertJsonPath('data.acceptance_criteria', ['Works']);
    }

    public function test_the_agent_update_still_takes_text(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        $this->asAgent($project)
            ->patchJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}", ['acceptance_criteria' => "- Works\n- Is fast"])
            ->assertOk()
            ->assertJsonPath('data.acceptance_criteria', ['Works', 'Is fast']);
    }
}
