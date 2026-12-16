<?php

namespace Tests\Feature\Api\Chat;

use App\Events\ChatChanged;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * A product owner or an admin clears the project's chat up to and including
 * one message; everyone's chat loses them, and what is left keeps its count.
 */
class ClearChatTest extends TestCase
{
    use ChatHelpers;
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner', $this->project);
    }

    public function test_clears_through_the_message_and_keeps_the_newer_ones(): void
    {
        $dev = $this->member('developer', $this->project);
        $this->said($this->project, $dev, 'Old');
        $last = $this->said($this->project, $this->token($dev, $this->project), 'Old, from an agent');
        $this->said($this->project, $dev, 'New');
        Event::fake([ChatChanged::class]);

        $this->actingAs($this->owner)->deleteJson(route('api.projects.chat.destroy', $this->project), ['through' => $last->id])
            ->assertOk()
            ->assertJsonPath('data.deleted', 2);

        $this->assertSame(['New'], ChatMessage::query()->where('project_id', $this->project->id)->pluck('body')->all());
        Event::assertDispatchedTimes(ChatChanged::class, 1);
    }

    public function test_another_projects_older_messages_stay(): void
    {
        $other = Project::factory()->create();
        $this->said($other, $this->owner, 'Elsewhere');
        $last = $this->said($this->project, $this->owner, 'Here');

        $this->actingAs($this->owner)->deleteJson(route('api.projects.chat.destroy', $this->project), ['through' => $last->id])->assertOk();

        $this->assertSame(['Elsewhere'], ChatMessage::query()->pluck('body')->all());
    }

    public function test_unread_counts_only_what_is_left(): void
    {
        $dev = $this->member('developer', $this->project);
        $reader = $this->member('stakeholder', $this->project);
        $this->said($this->project, $dev, 'Read');
        $this->actingAs($reader)->getJson(route('api.projects.chat.index', $this->project))->assertOk();
        $last = $this->said($this->project, $dev, 'Unread, cleared');
        $this->said($this->project, $dev, 'Unread, kept');

        $this->actingAs($this->owner)->deleteJson(route('api.projects.chat.destroy', $this->project), ['through' => $last->id])->assertOk();

        $this->actingAs($reader)->getJson(route('api.projects.chat.unread', $this->project))->assertOk()->assertJsonPath('data.unread', 1);
    }

    public function test_an_admin_may_and_developers_stakeholders_and_agents_may_not(): void
    {
        $dev = $this->member('developer', $this->project);
        $last = $this->said($this->project, $dev, 'Stays');
        $url = route('api.projects.chat.destroy', $this->project);

        $this->actingAs($dev)->deleteJson($url, ['through' => $last->id])->assertForbidden();
        $this->actingAs($this->member('stakeholder', $this->project))->deleteJson($url, ['through' => $last->id])->assertForbidden();
        $this->assertDatabaseCount('chat_messages', 1);

        $this->actingAs(User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]))->deleteJson($url, ['through' => $last->id])->assertOk();
        $this->assertDatabaseCount('chat_messages', 0);

        // An agent has no route of its own, and the dashboard's refuses its token.
        $this->app['auth']->forgetGuards();
        $bearer = AgentToken::mint($this->owner, 'agent', [$this->project])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$bearer)->deleteJson($url, ['through' => 1])->assertForbidden();
        $this->deleteJson("/api/agent/v1/projects/{$this->project->slug}/chat", ['through' => 1])->assertStatus(405);
    }

    public function test_through_is_required(): void
    {
        $this->actingAs($this->owner)->deleteJson(route('api.projects.chat.destroy', $this->project))->assertUnprocessable()->assertJsonValidationErrors('through');
    }

    public function test_clearing_nothing_tells_nobody(): void
    {
        $message = $this->said($this->project, $this->owner, 'Hi');
        $message->delete();
        Event::fake([ChatChanged::class]);

        $this->actingAs($this->owner)->deleteJson(route('api.projects.chat.destroy', $this->project), ['through' => $message->id])->assertOk()->assertJsonPath('data.deleted', 0);

        Event::assertNotDispatched(ChatChanged::class);
    }
}
