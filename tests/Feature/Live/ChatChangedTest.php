<?php

namespace Tests\Feature\Live;

use App\Events\ChatChanged;
use App\Events\ProjectChanged;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * A chat write tells the token's owner alone, by its own event: never a
 * ProjectChanged, so it never reaches the event feed or the tray. Reading tells
 * too (the unread count moved), but only when something became read.
 */
class ChatChangedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Project, 1: User, 2: PersonalAccessToken, 3: string}
     */
    private function chat(): array
    {
        $project = Project::factory()->create();
        $dev = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($dev->id, ['role' => 'developer']);
        $this->member($project);
        $new = $dev->createToken('agent', ["project:{$project->id}"]);

        return [$project, $dev, $new->accessToken, $new->plainTextToken];
    }

    private function member(Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => 'product-owner']);

        return $user;
    }

    private function asAgent(string $plain): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$plain);
    }

    private function assertToldOwner(User $owner, Project $project, PersonalAccessToken $token): void
    {
        Event::assertDispatchedTimes(ChatChanged::class, 1);
        $event = Event::dispatched(ChatChanged::class)->first()[0];
        $this->assertSame(['private-user.'.$owner->id], array_map(fn ($channel) => $channel->name, $event->broadcastOn()));
        $this->assertSame('chat.changed', $event->broadcastAs());
        $this->assertSame(['project' => $project->slug, 'token_id' => $token->id], $event->broadcastWith());
        Event::assertNotDispatched(ProjectChanged::class);
    }

    public function test_an_agent_report_tells_its_owner_alone(): void
    {
        [$project, $dev, $token, $plain] = $this->chat();
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->asAgent($plain)->postJson("/api/agent/v1/projects/{$project->slug}/chat", ['body' => 'Done'])->assertCreated();

        $this->assertToldOwner($dev, $project, $token);
    }

    public function test_a_reply_tells_the_owners_other_tabs(): void
    {
        [$project, $dev, $token] = $this->chat();
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->actingAs($dev)->postJson(route('api.projects.chats.messages.store', [$project, $token->id]), ['body' => 'Go on'])->assertCreated();

        $this->assertToldOwner($dev, $project, $token);
    }

    public function test_reading_tells_only_when_something_became_read(): void
    {
        [$project, $dev, $token, $plain] = $this->chat();
        ChatMessage::create(['project_id' => $project->id, 'token_id' => $token->id, 'sender' => 'agent', 'body' => 'Report']);
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->actingAs($dev)->getJson(route('api.projects.chats.messages.index', [$project, $token->id]))->assertOk();
        $this->assertToldOwner($dev, $project, $token);

        // Nothing left to read: no second notification.
        $this->actingAs($dev)->getJson(route('api.projects.chats.messages.index', [$project, $token->id]))->assertOk();
        $this->asAgent($plain)->getJson("/api/agent/v1/projects/{$project->slug}/chat")->assertOk();
        Event::assertDispatchedTimes(ChatChanged::class, 1);
    }

    public function test_the_agent_reading_its_humans_messages_tells_the_owner(): void
    {
        [$project, $dev, $token, $plain] = $this->chat();
        ChatMessage::create(['project_id' => $project->id, 'token_id' => $token->id, 'sender' => 'human', 'body' => 'Skip it']);
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->asAgent($plain)->getJson("/api/agent/v1/projects/{$project->slug}/chat")->assertOk();

        $this->assertToldOwner($dev, $project, $token);
    }
}
