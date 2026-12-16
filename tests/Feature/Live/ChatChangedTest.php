<?php

namespace Tests\Feature\Live;

use App\Events\ChatChanged;
use App\Events\ProjectChanged;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A message in the project chat tells every member, on their own channel, by
 * its own event: never a ProjectChanged, so it never reaches the event feed or
 * the tray. Reading tells only the reader (their other tabs' pill), and only
 * when something became read. An agent's read tells nobody.
 */
class ChatChangedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Project, 1: User, 2: User, 3: string}
     */
    private function chat(): array
    {
        $project = Project::factory()->create();
        $dev = User::factory()->create(['is_admin' => false]);
        $po = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($dev->id, ['role' => 'developer']);
        $project->users()->attach($po->id, ['role' => 'product-owner']);
        $plain = AgentToken::mint($dev, 'agent', [$project])->plainTextToken;

        return [$project, $dev, $po, $plain];
    }

    private function asAgent(string $plain): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$plain);
    }

    /**
     * @param  list<User>  $users
     */
    private function assertTold(array $users, Project $project): void
    {
        Event::assertDispatchedTimes(ChatChanged::class, 1);
        $event = Event::dispatched(ChatChanged::class)->first()[0];
        $expected = array_map(fn (User $user) => 'private-user.'.$user->id, $users);
        $actual = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual);
        $this->assertSame('chat.changed', $event->broadcastAs());
        $this->assertSame(['project' => $project->slug], $event->broadcastWith());
        Event::assertNotDispatched(ProjectChanged::class);
    }

    public function test_an_agent_report_tells_every_member(): void
    {
        [$project, $dev, $po, $plain] = $this->chat();
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->asAgent($plain)->postJson("/api/agent/v1/projects/{$project->slug}/chat", ['body' => 'Done'])->assertCreated();

        $this->assertTold([$dev, $po], $project);
    }

    public function test_a_members_message_tells_every_member(): void
    {
        [$project, $dev, $po] = $this->chat();
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->actingAs($po)->postJson(route('api.projects.chat.store', $project), ['body' => 'Hi'])->assertCreated();

        $this->assertTold([$dev, $po], $project);
    }

    public function test_reading_tells_the_reader_only_and_only_when_something_became_read(): void
    {
        [$project, $dev, $po, $plain] = $this->chat();
        ChatMessage::create(['project_id' => $project->id, 'user_id' => $po->id, 'sender' => 'human', 'body' => 'Hi']);
        Event::fake([ChatChanged::class, ProjectChanged::class]);

        $this->actingAs($dev)->getJson(route('api.projects.chat.index', $project))->assertOk();
        $this->assertTold([$dev], $project);

        $this->actingAs($dev)->getJson(route('api.projects.chat.index', $project))->assertOk();
        $this->asAgent($plain)->getJson("/api/agent/v1/projects/{$project->slug}/chat")->assertOk();
        Event::assertDispatchedTimes(ChatChanged::class, 1);
    }
}
