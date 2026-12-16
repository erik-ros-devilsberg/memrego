<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;
use Tests\TestCase;

/**
 * One token, many projects: each project on a token has its own "human sends to
 * review" setting.
 */
class TokenProjectsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, Project, Project} */
    private function ownerOfTwo(): array
    {
        $owner = User::factory()->create();
        $a = Project::factory()->create(['slug' => 'alpha']);
        $b = Project::factory()->create(['slug' => 'beta']);
        $a->users()->attach($owner->id, ['role' => 'product-owner']);
        $b->users()->attach($owner->id, ['role' => 'product-owner']);

        return [$owner, $a, $b];
    }

    private function asToken(NewAccessToken $new): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$new->plainTextToken}");
    }

    public function test_the_review_check_uses_the_setting_of_the_sprints_project(): void
    {
        [$owner, $a, $b] = $this->ownerOfTwo();
        $new = AgentToken::mint($owner, 'agent', [$a, $b]);
        TokenScope::setHumanSendsToReview($new->accessToken, $b, false);

        foreach ([[$a, 422], [$b, 200]] as [$project, $status]) {
            $sprint = Sprint::factory()->for($project)->create(['status' => SprintStatus::IN_PROGRESS]);
            $this->asToken($new)
                ->patchJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}", ['status' => 'review'])
                ->assertStatus($status);
        }
    }

    public function test_whoami_reports_the_setting_per_project(): void
    {
        [$owner, $a, $b] = $this->ownerOfTwo();
        $new = AgentToken::mint($owner, 'agent', [$a, $b]);
        TokenScope::setHumanSendsToReview($new->accessToken, $b, false);

        // The single flag is what older hub plugins read: on when it is on anywhere.
        $this->asToken($new)->getJson(route('api.agent.whoami'))
            ->assertOk()
            ->assertJsonPath('abilities', ["project:{$a->id}", "project:{$b->id}"])
            ->assertJsonPath('projects', ['alpha', 'beta'])
            ->assertJsonPath('human_sends_to_review', true)
            ->assertJsonPath('human_sends_to_review_on', ['alpha']);
    }

    public function test_deleting_a_token_or_a_project_takes_its_rows_along(): void
    {
        [$owner, $a, $b] = $this->ownerOfTwo();
        $token = AgentToken::mint($owner, 'agent', [$a, $b])->accessToken;

        DB::table('projects')->where('id', $a->id)->delete();
        $this->assertSame([$b->id], TokenScope::projectIds($token));

        $token->delete();
        $this->assertSame(0, DB::table('agent_token_projects')->count());
    }
}
