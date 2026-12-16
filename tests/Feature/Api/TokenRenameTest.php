<?php

namespace Tests\Feature\Api;

use App\Events\ChatChanged;
use App\Events\ProjectChanged;
use App\Models\AuditEvent;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Renaming an agent token in the dashboard: its owner, or a product owner (or
 * admin) for the project's tokens. The agent's earlier chat messages and
 * comments take the new name, and whoever sees them is told.
 */
class TokenRenameTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $dev;

    private PersonalAccessToken $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
        $this->dev = $this->member('developer');
        $this->token = AgentToken::mint($this->dev, 'Builder', [$this->project])->accessToken;
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(): string
    {
        return "/api/tokens/{$this->token->id}";
    }

    public function test_the_owner_renames_their_token(): void
    {
        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => 'Reviewer'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Reviewer')
            ->assertJsonPath('data.can.rename', true);

        $this->assertSame('Reviewer', $this->token->fresh()?->name);
        $audit = AuditEvent::query()->where('action', 'token.renamed')->sole();
        $this->assertSame(['from' => 'Builder', 'to' => 'Reviewer'], array_intersect_key($audit->details, ['from' => 1, 'to' => 1]));
    }

    public function test_a_product_owner_or_admin_cannot_rename_someone_elses_token(): void
    {
        foreach ([$this->member('product-owner'), User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()])] as $actor) {
            $this->actingAs($actor)->patchJson($this->url(), ['name' => 'Reviewer'])->assertForbidden();
        }

        $this->assertSame('Builder', $this->token->fresh()?->name);
    }

    public function test_another_developer_cannot_rename_the_token(): void
    {
        $other = $this->member('developer');

        $this->actingAs($other)->getJson("/api/projects/{$this->project->slug}/tokens")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->patchJson($this->url(), ['name' => 'Mine now'])->assertForbidden();

        $this->assertSame('Builder', $this->token->fresh()?->name);
    }

    public function test_a_name_is_required_and_bounded(): void
    {
        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($this->dev)->patchJson($this->url(), [])->assertUnprocessable();
    }

    public function test_unauthenticated_gets_401(): void
    {
        $this->patchJson($this->url(), ['name' => 'Reviewer'])->assertUnauthorized();
    }

    public function test_a_rename_renames_the_agents_earlier_messages_and_comments_and_tells(): void
    {
        $story = UserStory::factory()->create(['project_id' => $this->project->id, 'updated_at' => now()->subDay()]);
        $mine = $story->comments()->create(['user_id' => $this->dev->id, 'token_id' => $this->token->id, 'agent_name' => 'Builder', 'body' => 'Done.']);
        $person = $story->comments()->create(['user_id' => $this->dev->id, 'body' => 'By hand.']);
        $message = ChatMessage::create([
            'project_id' => $this->project->id, 'user_id' => $this->dev->id, 'token_id' => $this->token->id,
            'agent_name' => 'Builder', 'sender' => ChatMessage::AGENT, 'body' => 'Working.',
        ]);
        $before = $story->updated_at;
        Event::fake([ProjectChanged::class, ChatChanged::class]);

        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => 'Reviewer'])->assertOk();

        $this->assertSame('Reviewer', $mine->fresh()?->agent_name);
        $this->assertNull($person->fresh()?->agent_name);
        $this->assertSame('Reviewer', $message->fresh()?->agent_name);
        $this->assertTrue($story->fresh()?->updated_at->gt($before));
        Event::assertDispatched(ProjectChanged::class);
        Event::assertDispatched(ChatChanged::class);
    }
}
