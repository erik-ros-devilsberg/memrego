<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Support\AgentToken;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every sprint move goes through its action, so both surfaces refuse an
 * illegal move the same way, cancelling has its own ability, and a story added
 * to a proposed sprint gets the same status whichever endpoint adds it.
 */
class SprintTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function asAgent(string $role, bool $humanSendsToReview = false): self
    {
        $new = AgentToken::mint($this->member($role), 'agent', [$this->project]);
        TokenScope::setHumanSendsToReview($new->accessToken, $this->project, $humanSendsToReview);
        // Drop a session user an earlier call in the test signed in.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$new->plainTextToken}");
    }

    private function sprint(SprintStatus $status): Sprint
    {
        return Sprint::factory()->for($this->project)->create(['status' => $status]);
    }

    private function url(Sprint $sprint, string $action = ''): string
    {
        return "/api/projects/{$this->project->slug}/sprints/{$sprint->slug}".($action === '' ? '' : "/{$action}");
    }

    private function agentUrl(Sprint $sprint): string
    {
        return "/api/agent/v1/projects/{$this->project->slug}/sprints/{$sprint->slug}";
    }

    public function test_a_developer_cannot_cancel_a_sprint_on_either_surface(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);
        $developer = $this->member('developer');

        $this->actingAs($developer)->patchJson($this->url($sprint, 'cancel'))->assertForbidden();
        $this->actingAs($developer)->patchJson($this->url($sprint), ['status' => 'cancelled'])->assertForbidden();
        $this->asAgent('developer')->patchJson($this->agentUrl($sprint), ['status' => 'cancelled'])->assertForbidden();

        $this->assertSame(SprintStatus::IN_PROGRESS, $sprint->fresh()->status);
    }

    public function test_only_a_product_owner_in_the_dashboard_takes_back_an_approval(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->actingAs($this->member('developer'))->patchJson($this->url($sprint, 'unapprove'))->assertForbidden();
        $this->actingAs($this->member('stakeholder'))->patchJson($this->url($sprint, 'unapprove'))->assertForbidden();
        $this->asAgent('product-owner')->patchJson($this->url($sprint, 'unapprove'))->assertForbidden();
        $this->asAgent('product-owner')->patchJson($this->agentUrl($sprint), ['status' => 'proposed'])->assertUnprocessable();

        $this->assertSame(SprintStatus::IN_PROGRESS, $sprint->fresh()->status);
    }

    public function test_a_developer_may_still_edit_a_sprint(): void
    {
        $sprint = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->actingAs($this->member('developer'))->patchJson($this->url($sprint), ['name' => 'Renamed'])->assertOk();
        $this->asAgent('developer')->patchJson($this->agentUrl($sprint), ['status' => 'review'])->assertOk();
    }

    public function test_a_product_owner_cancels_a_sprint_on_either_surface(): void
    {
        $byEndpoint = $this->sprint(SprintStatus::IN_PROGRESS);
        $byAgent = $this->sprint(SprintStatus::PROPOSED);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($byEndpoint, 'cancel'))->assertOk();
        $this->asAgent('product-owner')->patchJson($this->agentUrl($byAgent), ['status' => 'cancelled'])->assertOk();

        $this->assertSame(SprintStatus::CANCELLED, $byEndpoint->fresh()->status);
        $this->assertSame(SprintStatus::CANCELLED, $byAgent->fresh()->status);
    }

    public function test_only_a_product_owner_is_told_they_may_cancel(): void
    {
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        foreach (['product-owner' => true, 'developer' => false] as $role => $may) {
            $this->actingAs($this->member($role))->getJson($this->url($sprint))
                ->assertOk()->assertJsonPath('data.can.cancel', $may);
        }
    }

    public function test_a_cancelled_sprint_is_uncancelled_back_to_proposed_on_either_surface(): void
    {
        $byHuman = $this->sprint(SprintStatus::CANCELLED);
        $byAgent = $this->sprint(SprintStatus::CANCELLED);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($byHuman), ['status' => 'proposed'])->assertOk();
        $this->asAgent('product-owner')->patchJson($this->agentUrl($byAgent), ['status' => 'proposed'])->assertOk();

        $this->assertSame(SprintStatus::PROPOSED, $byHuman->fresh()->status);
        $this->assertSame(SprintStatus::PROPOSED, $byAgent->fresh()->status);
    }

    public function test_a_cancelled_sprint_does_not_start_or_cancel_again(): void
    {
        $sprint = $this->sprint(SprintStatus::CANCELLED);
        $owner = $this->member('product-owner');

        $this->actingAs($owner)->patchJson($this->url($sprint), ['status' => 'in_progress'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($owner)->patchJson($this->url($sprint, 'cancel'))->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($owner)->patchJson($this->url($sprint, 'approve'))->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(SprintStatus::CANCELLED, $sprint->fresh()->status);
    }

    public function test_a_done_sprint_cannot_be_cancelled(): void
    {
        $sprint = $this->sprint(SprintStatus::DONE);
        $accepted = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::DONE]);
        $sprint->stories()->save($accepted);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($sprint, 'cancel'))
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(SprintStatus::DONE, $sprint->fresh()->status);
        $this->assertSame(UserStoryStatus::DONE, $accepted->fresh()->status);
    }

    public function test_a_proposed_sprint_cannot_skip_to_review_on_either_surface(): void
    {
        $sprint = $this->sprint(SprintStatus::PROPOSED);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($sprint), ['status' => 'review'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->asAgent('product-owner')->patchJson($this->agentUrl($sprint), ['status' => 'review'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(SprintStatus::PROPOSED, $sprint->fresh()->status);
    }

    public function test_a_refused_move_writes_nothing_else(): void
    {
        $sprint = $this->sprint(SprintStatus::CANCELLED);
        $story = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);

        $this->actingAs($this->member('product-owner'))
            ->patchJson($this->url($sprint), ['name' => 'Renamed', 'status' => 'in_progress', 'stories' => [$story->slug]])
            ->assertUnprocessable();

        $this->assertNotSame('Renamed', $sprint->fresh()->name);
        $this->assertSame(0, $sprint->stories()->count());
    }

    public function test_a_running_sprint_can_be_signed_off_and_sent_to_review_and_back(): void
    {
        $owner = $this->member('product-owner');
        $signedOff = $this->sprint(SprintStatus::IN_PROGRESS);
        $reviewed = $this->sprint(SprintStatus::IN_PROGRESS);

        $this->actingAs($owner)->patchJson($this->url($signedOff, 'close'))->assertOk();
        $this->actingAs($owner)->patchJson($this->url($reviewed), ['status' => 'review'])->assertOk();
        $this->actingAs($owner)->patchJson($this->url($reviewed), ['status' => 'in_progress'])->assertOk();

        $this->assertSame(SprintStatus::DONE, $signedOff->fresh()->status);
        $this->assertSame(SprintStatus::IN_PROGRESS, $reviewed->fresh()->status);
    }

    public function test_a_story_added_to_a_proposed_sprint_is_shaping_whichever_endpoint_adds_it(): void
    {
        $sprint = $this->sprint(SprintStatus::PROPOSED);
        $byList = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        $byPlan = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::BACKLOG]);
        $byAgent = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::READY]);
        $owner = $this->member('product-owner');

        $this->actingAs($owner)->patchJson($this->url($sprint), ['stories' => [$byList->slug]])->assertOk();
        $this->actingAs($owner)->putJson("/api/projects/{$this->project->slug}/stories/{$byPlan->slug}/sprint", ['sprint' => $sprint->slug])->assertOk();
        $this->asAgent('product-owner')->patchJson($this->agentUrl($sprint), ['stories' => [$byList->slug, $byPlan->slug, $byAgent->slug]])->assertOk();

        $this->assertSame(UserStoryStatus::SHAPING, $byList->fresh()->status);
        $this->assertSame(UserStoryStatus::SHAPING, $byPlan->fresh()->status);
        $this->assertSame(UserStoryStatus::SHAPING, $byAgent->fresh()->status);
    }

    public function test_a_story_taken_out_of_a_proposed_sprint_goes_back_to_the_backlog(): void
    {
        $sprint = $this->sprint(SprintStatus::PROPOSED);
        $story = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::SHAPING]);
        $accepted = UserStory::factory()->for($this->project)->create(['status' => UserStoryStatus::DONE]);
        $sprint->stories()->saveMany([$story, $accepted]);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($sprint), ['stories' => []])->assertOk();

        $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
        $this->assertSame(UserStoryStatus::DONE, $accepted->fresh()->status);
    }
}
