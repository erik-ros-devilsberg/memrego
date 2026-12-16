<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\StoryAcceptance;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every story move goes through its action, so both surfaces refuse an
 * illegal move the same way, and accepting records what the product owner
 * ticked without refusing.
 */
class StoryTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create(['definition_of_done' => ['Tests pass', 'Docs current']]);
        $this->owner = $this->member('product-owner');
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function asAgent(): self
    {
        $new = AgentToken::mint($this->member('product-owner'), 'agent', [$this->project]);
        // Drop a session user an earlier call in the test signed in.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$new->plainTextToken}");
    }

    private function story(UserStoryStatus $status): UserStory
    {
        return UserStory::factory()->for($this->project)->create([
            'status' => $status,
            'acceptance_criteria' => ['Shows the list', 'Saves the order'],
        ]);
    }

    private function url(UserStory $story, string $action = ''): string
    {
        return "/api/projects/{$this->project->slug}/stories/{$story->slug}".($action === '' ? '' : "/{$action}");
    }

    private function agentUrl(UserStory $story): string
    {
        return "/api/agent/v1/projects/{$this->project->slug}/stories/{$story->slug}";
    }

    public function test_accepting_records_what_was_ticked(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);

        $this->actingAs($this->owner)->patchJson($this->url($story, 'accept'), [
            'criteria' => [true, false],
            'definition_of_done' => [true, true],
        ])->assertOk()->assertJsonPath('data.status', 'done');

        $record = StoryAcceptance::where('user_story_id', $story->id)->sole();
        $this->assertSame($this->owner->id, $record->accepted_by);
        $this->assertSame([
            ['item' => 'Shows the list', 'met' => true],
            ['item' => 'Saves the order', 'met' => false],
        ], $record->criteria);
        $this->assertSame([
            ['item' => 'Tests pass', 'met' => true],
            ['item' => 'Docs current', 'met' => true],
        ], $record->definition_of_done);
    }

    public function test_accepting_with_nothing_ticked_is_not_refused(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);

        $this->actingAs($this->owner)->patchJson($this->url($story, 'accept'))->assertOk();

        $this->assertSame(UserStoryStatus::DONE, $story->fresh()->status);
        $record = StoryAcceptance::where('user_story_id', $story->id)->sole();
        $this->assertSame([false, false], array_column($record->criteria, 'met'));
        $this->assertSame([false, false], array_column($record->definition_of_done, 'met'));
    }

    public function test_ticks_must_be_true_or_false(): void
    {
        $story = $this->story(UserStoryStatus::IN_SPRINT);

        $this->actingAs($this->owner)->patchJson($this->url($story, 'accept'), ['criteria' => ['yes please']])
            ->assertUnprocessable()->assertJsonValidationErrors('criteria.0');

        $this->assertSame(UserStoryStatus::IN_SPRINT, $story->fresh()->status);
    }

    public function test_a_refused_accept_records_nothing(): void
    {
        $story = $this->story(UserStoryStatus::BACKLOG);

        $this->actingAs($this->owner)->patchJson($this->url($story, 'accept'))
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(0, StoryAcceptance::count());
    }

    public function test_a_done_story_does_not_regress_on_either_surface(): void
    {
        $story = $this->story(UserStoryStatus::DONE);

        $human = $this->actingAs($this->owner)->patchJson($this->url($story), ['status' => 'in_sprint'])
            ->assertUnprocessable()->assertJsonValidationErrors('status')->json('errors.status.0');
        $agent = $this->asAgent()->patchJson($this->agentUrl($story), ['status' => 'in_sprint'])
            ->assertUnprocessable()->assertJsonValidationErrors('status')->json('errors.status.0');

        $this->assertSame($human, $agent);
        $this->assertSame(UserStoryStatus::DONE, $story->fresh()->status);
    }

    public function test_a_refused_move_writes_nothing_else(): void
    {
        $story = $this->story(UserStoryStatus::ARCHIVED);

        $this->actingAs($this->owner)->patchJson($this->url($story), ['title' => 'Renamed', 'status' => 'in_sprint'])
            ->assertUnprocessable();

        $this->assertNotSame('Renamed', $story->fresh()->title);
    }

    public function test_reopening_a_done_story_works_on_either_surface(): void
    {
        $byHuman = $this->story(UserStoryStatus::DONE);
        $byAgent = $this->story(UserStoryStatus::DONE);

        $this->actingAs($this->owner)->patchJson($this->url($byHuman), ['status' => 'backlog', 'reopen' => true])->assertOk();
        $this->asAgent()->patchJson($this->agentUrl($byAgent), ['status' => 'backlog', 'reopen' => true])->assertOk();

        $this->assertSame(UserStoryStatus::BACKLOG, $byHuman->fresh()->status);
        $this->assertSame(UserStoryStatus::BACKLOG, $byAgent->fresh()->status);
    }

    public function test_archiving_works_on_either_surface(): void
    {
        $byHuman = $this->story(UserStoryStatus::BACKLOG);
        $byAgent = $this->story(UserStoryStatus::SHAPING);

        $this->actingAs($this->owner)->deleteJson($this->url($byHuman))->assertOk();
        $this->asAgent()->deleteJson($this->agentUrl($byAgent))->assertOk();

        $this->assertSame(UserStoryStatus::ARCHIVED, $byHuman->fresh()->status);
        $this->assertSame(UserStoryStatus::ARCHIVED, $byAgent->fresh()->status);
    }
}
