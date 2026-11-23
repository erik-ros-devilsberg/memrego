<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every slug is lower-case words joined by single hyphens, on both surfaces. A
 * slug ends up in URLs, so anything else (dots, slashes, percent signs) is refused.
 */
class SlugFormatTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['slug' => 'alpha']);
        $this->owner = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
        UserStory::factory()->create(['project_id' => $this->project->id, 'slug' => '1-story']);
        Sprint::factory()->create(['project_id' => $this->project->id, 'slug' => 'week-1', 'status' => 'proposed']);
    }

    /** @return array<string, array{string}> */
    public static function badSlugs(): array
    {
        return [
            'traversal' => ['%2e%2e%2f%2e%2e%2fusers%2f7%3f'],
            'dots and slashes' => ['../../users/7'],
            'upper case' => ['Story-One'],
            'space' => ['story one'],
            'double hyphen' => ['story--one'],
            'leading hyphen' => ['-story'],
            'trailing hyphen' => ['story-'],
            'underscore' => ['story_one'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function humanWrites(): array
    {
        return [
            'create project' => ['POST', '/api/projects'],
            'rename project' => ['PATCH', '/api/projects/alpha'],
            'create story' => ['POST', '/api/projects/alpha/stories'],
            'rename story' => ['PATCH', '/api/projects/alpha/stories/1-story'],
            'create sprint' => ['POST', '/api/projects/alpha/sprints'],
            'rename sprint' => ['PATCH', '/api/projects/alpha/sprints/week-1'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function agentWrites(): array
    {
        return [
            'create story' => ['POST', '/api/agent/v1/projects/alpha/stories'],
            'rename story' => ['PATCH', '/api/agent/v1/projects/alpha/stories/1-story'],
            'create sprint' => ['POST', '/api/agent/v1/projects/alpha/sprints'],
            'rename sprint' => ['PATCH', '/api/agent/v1/projects/alpha/sprints/week-1'],
        ];
    }

    #[DataProvider('humanWrites')]
    public function test_the_dashboard_refuses_a_bad_slug(string $method, string $uri): void
    {
        foreach (self::badSlugs() as [$slug]) {
            $this->actingAs($this->owner)
                ->json($method, $uri, ['slug' => $slug])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
        }
    }

    #[DataProvider('agentWrites')]
    public function test_the_agent_api_refuses_a_bad_slug(string $method, string $uri): void
    {
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;

        foreach (self::badSlugs() as [$slug]) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->json($method, $uri, ['slug' => $slug])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('slug');
        }
    }

    public function test_a_good_slug_is_accepted(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(route('api.projects.update', $this->project), ['slug' => 'alpha-2'])
            ->assertOk();
    }
}
