<?php

namespace Tests\Feature\Api\Agent;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\StoryComment;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Story comments are the thread between the product owner, the developers and
 * their agents: agents read and add them through their own endpoint, as their
 * human. Edit and delete stay on the dashboard.
 */
class StoryCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function asAgent(User $user, Project $project): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.AgentToken::mint($user, 'agent', [$project])->plainTextToken);
    }

    private function url(Project $project, UserStory $story): string
    {
        return "/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}/comments";
    }

    private function comment(UserStory $story, ?User $author, string $body, string $at): StoryComment
    {
        $comment = $story->comments()->create(['user_id' => $author?->id, 'body' => $body]);
        $comment->forceFill(['created_at' => $at])->save();

        return $comment;
    }

    public function test_an_agent_lists_the_comments_newest_first(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);
        $this->comment($story, $owner, 'First', '2026-10-01 10:00:00');
        $this->comment($story, null, 'From someone gone', '2026-10-02 10:00:00');

        $this->asAgent($this->member('developer', $project), $project)
            ->getJson($this->url($project, $story))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'From someone gone')
            ->assertJsonPath('data.0.author', null)
            ->assertJsonPath('data.1.body', 'First')
            ->assertJsonPath('data.1.author.name', $owner->name)
            ->assertJsonPath('data.1.edited', false)
            ->assertJsonMissingPath('data.1.can');
    }

    public function test_an_agent_adds_a_comment_as_its_human_and_the_dashboard_is_told(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);
        Event::fake([ProjectChanged::class]);

        $this->asAgent($dev, $project)
            ->postJson($this->url($project, $story), ['body' => 'Which endpoint takes the slug?'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Which endpoint takes the slug?')
            ->assertJsonPath('data.author.id', $dev->id)
            ->assertJsonPath('data.edited', false)
            ->assertJsonMissingPath('data.can');

        $this->assertSame($dev->id, StoryComment::sole()->user_id);
        Event::assertDispatchedTimes(ProjectChanged::class, 1);
        $event = Event::dispatched(ProjectChanged::class)->first()[0];
        $told = array_map(fn ($change) => [$change['type'], $change['id']], $event->broadcastWith()['changes']);
        $this->assertContains(['story', $story->id], $told);
    }

    public function test_a_comment_moves_the_comment_count_on_the_agent_story_read(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);

        $this->asAgent($dev, $project)->postJson($this->url($project, $story), ['body' => 'One'])->assertCreated();

        $this->asAgent($dev, $project)
            ->getJson("/api/agent/v1/projects/{$project->slug}/stories/{$story->slug}")
            ->assertOk()
            ->assertJsonPath('data.comment_count', 1);
    }

    public function test_a_body_is_required_and_at_most_2000_characters(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $dev = $this->member('developer', $project);

        $this->asAgent($dev, $project)->postJson($this->url($project, $story), ['body' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->asAgent($dev, $project)->postJson($this->url($project, $story), ['body' => str_repeat('a', 2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->assertSame(0, StoryComment::count());
    }

    public function test_a_story_of_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $other = UserStory::factory()->create(['project_id' => Project::factory()->create()->id]);
        $dev = $this->member('developer', $project);

        $this->asAgent($dev, $project)->getJson($this->url($project, $other))->assertNotFound();
        $this->asAgent($dev, $project)->postJson($this->url($project, $other), ['body' => 'Hi'])->assertNotFound();
    }

    public function test_a_token_for_another_project_is_forbidden(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $elsewhere = Project::factory()->create();

        $this->asAgent($this->member('developer', $elsewhere), $elsewhere)
            ->getJson($this->url($project, $story))
            ->assertForbidden();
    }
}
