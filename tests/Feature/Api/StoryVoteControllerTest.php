<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\StoryVote;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoryVoteControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function story(Project $project): UserStory
    {
        return UserStory::factory()->create(['project_id' => $project->id]);
    }

    /**
     * Cast and withdraw share one URL (PUT vs DELETE); both route names resolve to it.
     */
    private function voteUrl(Project $project, UserStory $story, string $name = 'api.projects.stories.vote'): string
    {
        return route($name, ['project' => $project->slug, 'story' => $story->slug]);
    }

    // --- Access ---------------------------------------------------------------

    public function test_unauthenticated_cannot_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->putJson($this->voteUrl($project, $story), ['direction' => 'up'])
            ->assertStatus(401);
    }

    public function test_non_member_cannot_vote_and_gets_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $outsider = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);

        $this->actingAs($outsider)
            ->putJson($this->voteUrl($project, $story), ['direction' => 'up'])
            ->assertStatus(404);

        $this->assertDatabaseCount('story_votes', 0);
    }

    public function test_agent_token_cannot_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $token = $member->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        // Voting lives on the session-only human surface; a token is rejected the
        // same way it is for every other human route (403), and there is no agent
        // vote route at all.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson($this->voteUrl($project, $story), ['direction' => 'up'])
            ->assertStatus(403);
    }

    // --- Casting --------------------------------------------------------------

    public function test_member_can_cast_an_up_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)
            ->putJson($this->voteUrl($project, $story), ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 1)
            ->assertJsonPath('data.down_votes', 0)
            ->assertJsonPath('data.my_vote', 'up');

        $this->assertDatabaseHas('story_votes', [
            'user_story_id' => $story->id,
            'user_id' => $member->id,
            'value' => StoryVote::UP,
        ]);
    }

    public function test_member_can_cast_a_down_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('developer', $project);

        $this->actingAs($member)
            ->putJson($this->voteUrl($project, $story), ['direction' => 'down'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 0)
            ->assertJsonPath('data.down_votes', 1)
            ->assertJsonPath('data.my_vote', 'down');
    }

    public function test_invalid_direction_is_rejected(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)
            ->putJson($this->voteUrl($project, $story), ['direction' => 'sideways'])
            ->assertStatus(422);
    }

    // --- Switching / idempotency / withdrawal ---------------------------------

    public function test_withdrawing_deletes_the_vote_through_the_model(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('developer', $project);
        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();
        $deleted = 0;
        StoryVote::deleted(function () use (&$deleted) {
            $deleted++;
        });

        $this->actingAs($member)->deleteJson($this->voteUrl($project, $story, 'api.projects.stories.vote.withdraw'))
            ->assertOk()
            ->assertJsonPath('data.up_votes', 0);

        $this->assertSame(1, $deleted);
    }

    public function test_revoting_the_same_direction_is_idempotent(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();
        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 1);

        // The unique (story, user) constraint means the second vote replaced the
        // first rather than adding a row.
        $this->assertDatabaseCount('story_votes', 1);
    }

    public function test_voting_the_opposite_direction_switches_the_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();
        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'down'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 0)
            ->assertJsonPath('data.down_votes', 1)
            ->assertJsonPath('data.my_vote', 'down');

        $this->assertDatabaseCount('story_votes', 1);
    }

    public function test_withdraw_removes_the_vote(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();

        $this->actingAs($member)
            ->deleteJson($this->voteUrl($project, $story, 'api.projects.stories.vote.withdraw'))
            ->assertOk()
            ->assertJsonPath('data.up_votes', 0)
            ->assertJsonPath('data.my_vote', null);

        $this->assertDatabaseCount('story_votes', 0);
    }

    public function test_withdraw_with_no_existing_vote_is_a_noop(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)
            ->deleteJson($this->voteUrl($project, $story, 'api.projects.stories.vote.withdraw'))
            ->assertOk()
            ->assertJsonPath('data.my_vote', null);
    }

    // --- Aggregation across users + presentation ------------------------------

    public function test_counts_aggregate_across_members_and_my_vote_is_per_viewer(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $a = $this->member('stakeholder', $project);
        $b = $this->member('developer', $project);
        $c = $this->member('product-owner', $project);

        $this->actingAs($a)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();
        $this->actingAs($b)->putJson($this->voteUrl($project, $story), ['direction' => 'up'])->assertOk();

        // c casts down and reads back the tally plus their own vote.
        $this->actingAs($c)->putJson($this->voteUrl($project, $story), ['direction' => 'down'])
            ->assertOk()
            ->assertJsonPath('data.up_votes', 2)
            ->assertJsonPath('data.down_votes', 1)
            ->assertJsonPath('data.my_vote', 'down');

        // a reads the story detail: same tally, but their own vote is up.
        $this->actingAs($a)
            ->getJson(route('projects.stories.show', ['project' => $project->slug, 'story' => $story->slug]))
            ->assertOk()
            ->assertJsonPath('data.up_votes', 2)
            ->assertJsonPath('data.down_votes', 1)
            ->assertJsonPath('data.my_vote', 'up');
    }

    public function test_story_index_exposes_vote_fields_for_every_story(): void
    {
        $project = Project::factory()->create();
        $one = $this->story($project);
        $two = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)->putJson($this->voteUrl($project, $one), ['direction' => 'up'])->assertOk();

        $response = $this->actingAs($member)
            ->getJson(route('projects.stories.index', ['project' => $project->slug]))
            ->assertOk();

        // Every story row carries the three vote fields; the voted one reflects
        // the member's own vote, the other is a clean zero/null.
        foreach ($response->json('data') as $row) {
            $this->assertArrayHasKey('up_votes', $row);
            $this->assertArrayHasKey('down_votes', $row);
            $this->assertArrayHasKey('my_vote', $row);
        }

        $voted = collect($response->json('data'))->firstWhere('slug', $one->slug);
        $unvoted = collect($response->json('data'))->firstWhere('slug', $two->slug);
        $this->assertSame(1, $voted['up_votes']);
        $this->assertSame('up', $voted['my_vote']);
        $this->assertSame(0, $unvoted['up_votes']);
        $this->assertNull($unvoted['my_vote']);
    }
}
