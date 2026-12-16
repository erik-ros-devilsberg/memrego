<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionVote;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Up/down votes on a request: any member votes on a new or promoted request,
 * human-only (session surface). The request row carries the tally and the
 * viewer's own vote wherever it is returned.
 */
class SubmissionVoteTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function request(Project $project, array $attributes = []): Submission
    {
        return Submission::factory()->create(['project_id' => $project->id] + $attributes);
    }

    private function url(Project $project, Submission $submission): string
    {
        return route('api.projects.submissions.vote', [$project, $submission]);
    }

    public function test_any_member_votes_up_or_down_and_the_row_carries_the_tally(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $stakeholder = $this->member('stakeholder', $project);
        $developer = $this->member('developer', $project);

        $this->actingAs($stakeholder)->putJson($this->url($project, $submission), ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 1)
            ->assertJsonPath('data.down_votes', 0)
            ->assertJsonPath('data.my_vote', 'up');
        $this->actingAs($developer)->putJson($this->url($project, $submission), ['direction' => 'down'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 1)
            ->assertJsonPath('data.down_votes', 1)
            ->assertJsonPath('data.my_vote', 'down');
    }

    public function test_voting_again_switches_and_withdrawing_removes_it(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('developer', $project);
        $url = $this->url($project, $submission);

        $this->actingAs($member)->putJson($url, ['direction' => 'up'])->assertOk();
        $this->actingAs($member)->putJson($url, ['direction' => 'down'])
            ->assertJsonPath('data.up_votes', 0)
            ->assertJsonPath('data.down_votes', 1);
        $this->actingAs($member)->deleteJson($url)
            ->assertOk()
            ->assertJsonPath('data.down_votes', 0)
            ->assertJsonPath('data.my_vote', null);
        $this->assertSame(0, SubmissionVote::count());
    }

    public function test_withdrawing_without_a_vote_is_a_no_op(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);

        $this->actingAs($this->member('developer', $project))->deleteJson($this->url($project, $submission))
            ->assertOk()
            ->assertJsonPath('data.up_votes', 0);
    }

    public function test_a_promoted_request_takes_votes(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = $this->request($project, ['status' => SubmissionStatus::PROMOTED, 'user_story_id' => $story->id]);

        $this->actingAs($this->member('stakeholder', $project))->putJson($this->url($project, $submission), ['direction' => 'up'])
            ->assertOk();
    }

    public function test_a_done_or_declined_request_takes_no_vote(): void
    {
        $project = Project::factory()->create();
        $member = $this->member('developer', $project);

        foreach ([SubmissionStatus::DONE, SubmissionStatus::DECLINED] as $status) {
            $submission = $this->request($project, ['status' => $status]);
            $this->actingAs($member)->putJson($this->url($project, $submission), ['direction' => 'up'])
                ->assertStatus(422)->assertJsonValidationErrors('status');
            $this->actingAs($member)->deleteJson($this->url($project, $submission))
                ->assertStatus(422)->assertJsonValidationErrors('status');
        }
        $this->assertSame(0, SubmissionVote::count());
    }

    public function test_the_direction_is_up_or_down(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);

        $this->actingAs($this->member('developer', $project))->putJson($this->url($project, $submission), ['direction' => 'sideways'])
            ->assertStatus(422)->assertJsonValidationErrors('direction');
    }

    public function test_a_non_member_gets_404_and_a_guest_401(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->actingAs($outsider)->putJson($this->url($project, $submission), ['direction' => 'up'])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->putJson($this->url($project, $submission), ['direction' => 'up'])->assertUnauthorized();
    }

    public function test_an_agent_token_cannot_vote(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $token = AgentToken::mint($this->member('developer', $project), 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson($this->url($project, $submission), ['direction' => 'up'])
            ->assertForbidden();
    }

    public function test_every_request_read_carries_the_tally_and_my_vote(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $voter = $this->member('developer', $project);
        $other = $this->member('stakeholder', $project);
        SubmissionVote::create(['submission_id' => $submission->id, 'user_id' => $voter->id, 'value' => SubmissionVote::UP]);

        $this->actingAs($voter)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertJsonPath('data.0.up_votes', 1)
            ->assertJsonPath('data.0.my_vote', 'up');
        $this->actingAs($other)->getJson("/api/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertJsonPath('data.up_votes', 1)
            ->assertJsonPath('data.my_vote', null);
    }

    public function test_a_write_that_returns_the_row_keeps_the_tally(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $submission = $this->request($project);
        SubmissionVote::create(['submission_id' => $submission->id, 'user_id' => $owner->id, 'value' => SubmissionVote::UP]);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/submissions/{$submission->id}", ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 1)
            ->assertJsonPath('data.my_vote', 'up');
    }

    public function test_a_deleted_request_takes_its_votes_with_it(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        SubmissionVote::create(['submission_id' => $submission->id, 'user_id' => $this->member('developer', $project)->id, 'value' => SubmissionVote::UP]);

        $submission->delete();

        $this->assertSame(0, SubmissionVote::count());
    }
}
