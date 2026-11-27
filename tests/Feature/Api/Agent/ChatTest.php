<?php

namespace Tests\Feature\Api\Agent;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * The agent's side of the project's one chat: each turn it reads what anyone
 * but itself posted since its last read (people and other agents) and posts its
 * progress under its own name.
 */
class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * @param  list<Project>  $projects
     * @return array{0: string, 1: PersonalAccessToken}
     */
    private function token(User $user, array $projects): array
    {
        $new = $user->createToken('agent', array_map(fn (Project $project) => TokenScope::ability($project), $projects));

        return [$new->plainTextToken, $new->accessToken];
    }

    private function asAgent(string $plain): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$plain);
    }

    private function url(Project $project, string $query = ''): string
    {
        return "/api/agent/v1/projects/{$project->slug}/chat{$query}";
    }

    /**
     * A message in the project's chat: from a person, or from an agent token.
     */
    private function said(Project $project, User|PersonalAccessToken $from, string $body): ChatMessage
    {
        return ChatMessage::create($from instanceof User
            ? ['project_id' => $project->id, 'user_id' => $from->id, 'sender' => 'human', 'body' => $body]
            : ['project_id' => $project->id, 'user_id' => $from->tokenable_id, 'token_id' => $from->id, 'agent_name' => $from->name, 'sender' => 'agent', 'body' => $body]);
    }

    public function test_an_agent_posts_its_progress_to_the_project_chat_under_its_name(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('developer', $project);
        $owner->forceFill(['name' => 'Ada'])->save();
        [$plain, $token] = $this->token($owner, [$project]);

        $this->asAgent($plain)->postJson($this->url($project), ['body' => 'Work package 3 done; starting 4.'])
            ->assertCreated()
            ->assertJsonPath('data.sender', 'agent')
            ->assertJsonPath('data.agent', 'agent')
            ->assertJsonPath('data.author', ['id' => $owner->id, 'name' => 'Ada'])
            ->assertJsonPath('data.body', 'Work package 3 done; starting 4.');

        $message = ChatMessage::sole();
        $this->assertSame($token->id, $message->token_id);
        $this->assertSame($owner->id, $message->user_id);
        $this->assertSame('agent', $message->agent_name);
        $this->assertSame($project->id, $message->project_id);
    }

    public function test_an_agent_reads_what_anyone_but_itself_posted_since_its_last_read(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('developer', $project);
        $po = $this->member('product-owner', $project);
        [$plain, $token] = $this->token($owner, [$project]);
        [, $sibling] = $this->token($this->member('developer', $project), [$project]);
        $this->said($project, $owner, 'Skip the docs');
        $this->said($project, $token, 'My report');
        $this->said($project, $po, 'Story 3 first');
        $this->said($project, $sibling, 'I took work package 4');

        $this->asAgent($plain)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.*.body', ['Skip the docs', 'Story 3 first', 'I took work package 4']);

        // Read now: the next turn has only what came in since.
        $this->said($project, $po, 'And run the gates');
        $this->asAgent($plain)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.*.body', ['And run the gates']);
        $this->asAgent($plain)->getJson($this->url($project))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_new_agent_starts_at_its_creation_not_at_the_whole_history(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('developer', $project);
        Carbon::setTestNow('2026-11-01 10:00:00');
        $this->said($project, $owner, 'Long ago');
        Carbon::setTestNow('2026-11-20 10:00:00');
        [$plain] = $this->token($owner, [$project]);
        Carbon::setTestNow('2026-11-20 11:00:00');
        $this->said($project, $owner, 'Welcome');
        Carbon::setTestNow();

        $this->asAgent($plain)->getJson($this->url($project))->assertOk()->assertJsonPath('data.*.body', ['Welcome']);
    }

    public function test_an_agent_reads_the_whole_history_oldest_first_its_own_included(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('developer', $project);
        [$plain, $token] = $this->token($owner, [$project]);
        $this->said($project, $owner, 'One');
        $this->said($project, $token, 'Two');
        $this->said($project, $owner, 'Three');

        $this->asAgent($plain)->getJson($this->url($project, '?all=1'))
            ->assertOk()
            ->assertJsonPath('data.*.body', ['One', 'Two', 'Three']);

        // Read up to there.
        $this->asAgent($plain)->getJson($this->url($project))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_agent_never_reads_another_projects_chat(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $other->users()->attach($dev->id, ['role' => 'developer']);
        [$plain] = $this->token($dev, [$project, $other]);
        $this->said($other, $dev, 'In the other project');

        $this->asAgent($plain)->getJson($this->url($project, '?all=1'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_body_is_required_and_at_most_4000_characters(): void
    {
        $project = Project::factory()->create();
        [$plain] = $this->token($this->member('developer', $project), [$project]);

        $this->asAgent($plain)->postJson($this->url($project), ['body' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->asAgent($plain)->postJson($this->url($project), ['body' => str_repeat('a', 4001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
        $this->assertSame(0, ChatMessage::count());
    }

    public function test_a_project_outside_the_token_is_forbidden(): void
    {
        $project = Project::factory()->create();
        $elsewhere = Project::factory()->create();
        [$plain] = $this->token($this->member('developer', $elsewhere), [$elsewhere]);

        $this->asAgent($plain)->getJson($this->url($project))->assertForbidden();
        $this->asAgent($plain)->postJson($this->url($project), ['body' => 'Hi'])->assertForbidden();
    }
}
