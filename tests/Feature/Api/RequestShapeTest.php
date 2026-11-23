<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A request row has an explicit set of fields on each surface, the same in a
 * list and on its own: a new column or a loaded relation never ships by
 * accident.
 */
class RequestShapeTest extends TestCase
{
    use RefreshDatabase;

    private const COMMON = [
        'id', 'project_id', 'user_id', 'user_story_id', 'type', 'title', 'body', 'status', 'decline_reason',
        'created_at', 'updated_at', 'comment_count', 'user_story', 'images',
    ];

    private const DASHBOARD = ['filed_by', 'up_votes', 'down_votes', 'my_vote', 'can'];

    private Project $project;

    private User $owner;

    private Submission $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->owner->id, ['role' => 'product-owner']);
        $story = UserStory::factory()->for($this->project)->create();
        $this->request = Submission::factory()->create([
            'project_id' => $this->project->id, 'user_id' => $this->owner->id, 'user_story_id' => $story->id,
        ]);
    }

    private function assertKeys(array $expected, array $row): void
    {
        $actual = array_keys($row);
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
    }

    public function test_the_dashboard_row_is_the_same_in_a_list_and_on_its_own(): void
    {
        $base = "/api/projects/{$this->project->slug}/submissions";
        $one = $this->actingAs($this->owner)->getJson("{$base}/{$this->request->id}")->assertOk()->json('data');
        $listed = $this->actingAs($this->owner)->getJson($base)->assertOk()->json('data.0');

        $this->assertKeys([...self::COMMON, ...self::DASHBOARD], $one);
        $this->assertKeys([...self::COMMON, ...self::DASHBOARD], $listed);
        $this->assertSame(['slug', 'title', 'status'], array_keys($one['user_story']));
        $this->assertSame(['id', 'name'], array_keys($one['filed_by']));
    }

    public function test_the_agent_row_is_the_same_in_a_list_and_on_its_own(): void
    {
        $token = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;
        $agent = $this->withHeader('Authorization', "Bearer {$token}");
        $base = "/api/agent/v1/projects/{$this->project->slug}/submissions";

        $this->assertKeys(self::COMMON, $agent->getJson("{$base}/{$this->request->id}")->assertOk()->json('data'));
        $this->assertKeys(self::COMMON, $agent->getJson($base)->assertOk()->json('data.0'));
    }
}
