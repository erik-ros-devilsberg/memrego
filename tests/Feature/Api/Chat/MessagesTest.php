<?php

namespace Tests\Feature\Api\Chat;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One chat on the human surface: its owner reads the timeline (which reads the
 * agent's messages) and replies. Nobody else reaches it.
 */
class MessagesTest extends TestCase
{
    use ChatHelpers;
    use RefreshDatabase;

    public function test_the_owner_reads_the_timeline_oldest_first_and_it_becomes_read(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $token = $this->token($dev, [$project->slug]);
        $this->message($project, $token, 'agent', 'Started');
        $this->message($project, $token, 'human', 'Go on');
        $this->message($project, $token, 'agent', 'Done');

        $this->actingAs($dev)->getJson(route('api.projects.chats.messages.index', [$project, $token->id]))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.body', 'Started')
            ->assertJsonPath('data.0.sender', 'agent')
            ->assertJsonPath('data.2.body', 'Done');

        $this->assertSame(0, ChatMessage::where('sender', 'agent')->whereNull('read_at')->count());
        // The human's own message waits for the agent's next turn.
        $this->assertNull(ChatMessage::where('sender', 'human')->sole()->read_at);
    }

    public function test_the_owner_replies(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $token = $this->token($dev, [$project->slug]);

        $this->actingAs($dev)->postJson(route('api.projects.chats.messages.store', [$project, $token->id]), ['body' => 'Skip the docs'])
            ->assertCreated()
            ->assertJsonPath('data.sender', 'human')
            ->assertJsonPath('data.body', 'Skip the docs');

        $this->assertSame($token->id, ChatMessage::sole()->token_id);
    }

    public function test_a_body_is_required_and_at_most_4000_characters(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $url = route('api.projects.chats.messages.store', [$project, $this->token($dev, [$project->slug])->id]);

        $this->actingAs($dev)->postJson($url, ['body' => ''])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($dev)->postJson($url, ['body' => str_repeat('a', 4001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_nobody_but_the_owner_reaches_a_chat(): void
    {
        $project = Project::factory()->create();
        $token = $this->token($this->member('developer', $project), [$project->slug]);
        $this->message($project, $token, 'agent', 'Private');
        $admin = User::factory()->create(['is_admin' => true]);

        foreach ([$this->member('product-owner', $project), $admin] as $user) {
            $this->actingAs($user)->getJson(route('api.projects.chats.messages.index', [$project, $token->id]))->assertNotFound();
            $this->actingAs($user)->postJson(route('api.projects.chats.messages.store', [$project, $token->id]), ['body' => 'Hi'])->assertNotFound();
        }
        $this->assertNull(ChatMessage::sole()->read_at);
    }

    public function test_a_token_of_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $other->users()->attach($dev->id, ['role' => 'developer']);
        $token = $this->token($dev, [$other->slug]);

        $this->actingAs($dev)->getJson(route('api.projects.chats.messages.index', [$project, $token->id]))->assertNotFound();
    }
}
