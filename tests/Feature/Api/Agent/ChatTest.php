<?php

namespace Tests\Feature\Api\Agent;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * The turn-based chat between a human and their agent: one per project per
 * token. Each turn the agent reads what its human wrote since its last turn and
 * posts its progress.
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

    private function message(Project $project, PersonalAccessToken $token, string $sender, string $body, ?string $readAt = null): ChatMessage
    {
        return ChatMessage::create([
            'project_id' => $project->id,
            'token_id' => $token->id,
            'sender' => $sender,
            'body' => $body,
            'read_at' => $readAt,
        ]);
    }

    public function test_an_agent_posts_its_progress(): void
    {
        $project = Project::factory()->create();
        [$plain, $token] = $this->token($this->member('developer', $project), [$project]);

        $this->asAgent($plain)->postJson($this->url($project), ['body' => 'Work package 3 done; starting 4.'])
            ->assertCreated()
            ->assertJsonPath('data.sender', 'agent')
            ->assertJsonPath('data.body', 'Work package 3 done; starting 4.');

        $message = ChatMessage::sole();
        $this->assertSame($token->id, $message->token_id);
        $this->assertSame($project->id, $message->project_id);
        $this->assertNull($message->read_at);
    }

    public function test_an_agent_reads_what_its_human_wrote_since_its_last_turn(): void
    {
        $project = Project::factory()->create();
        [$plain, $token] = $this->token($this->member('developer', $project), [$project]);
        $this->message($project, $token, 'human', 'Seen before', '2026-11-01 10:00:00');
        $this->message($project, $token, 'agent', 'My report');
        $this->message($project, $token, 'human', 'Skip the docs');
        $this->message($project, $token, 'human', 'And run the gates');

        $this->asAgent($plain)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'Skip the docs')
            ->assertJsonPath('data.1.body', 'And run the gates');

        // Read now: the next turn has nothing new.
        $this->asAgent($plain)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_an_agent_reads_the_whole_history_oldest_first(): void
    {
        $project = Project::factory()->create();
        [$plain, $token] = $this->token($this->member('developer', $project), [$project]);
        $this->message($project, $token, 'human', 'One', '2026-11-01 10:00:00');
        $this->message($project, $token, 'agent', 'Two');
        $this->message($project, $token, 'human', 'Three');

        $this->asAgent($plain)->getJson($this->url($project, '?all=1'))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.body', 'One')
            ->assertJsonPath('data.2.body', 'Three');

        $this->assertSame(0, ChatMessage::where('sender', 'human')->whereNull('read_at')->count());
    }

    public function test_an_agent_never_reads_another_tokens_or_projects_chat(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $other->users()->attach($dev->id, ['role' => 'developer']);
        [$plain, $token] = $this->token($dev, [$project, $other]);
        [, $sibling] = $this->token($dev, [$project]);
        $this->message($project, $sibling, 'human', 'For the other agent');
        $this->message($other, $token, 'human', 'In the other project');

        $this->asAgent($plain)->getJson($this->url($project, '?all=1'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->assertSame(2, ChatMessage::whereNull('read_at')->count());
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

    public function test_revoking_the_token_deletes_its_chat(): void
    {
        $project = Project::factory()->create();
        [, $token] = $this->token($this->member('developer', $project), [$project]);
        $this->message($project, $token, 'agent', 'Report');

        $token->delete();

        $this->assertSame(0, ChatMessage::count());
    }
}
