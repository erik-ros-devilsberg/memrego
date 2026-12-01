<?php

namespace Tests\Feature\Api;

use App\Events\ChatChanged;
use App\Events\ProjectChanged;
use App\Models\AuditEvent;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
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
        $this->token = $this->dev->createToken('Builder', ["project:{$this->project->id}"])->accessToken;
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(?PersonalAccessToken $token = null): string
    {
        return "/api/projects/{$this->project->slug}/tokens/".($token ?? $this->token)->id;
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

    public function test_a_product_owner_renames_a_members_token(): void
    {
        $this->actingAs($this->member('product-owner'))->patchJson($this->url(), ['name' => 'Reviewer'])->assertOk();

        $this->assertSame('Reviewer', $this->token->fresh()?->name);
    }

    public function test_another_developer_cannot_rename_the_token(): void
    {
        $other = $this->member('developer');

        $this->actingAs($other)->getJson("/api/projects/{$this->project->slug}/tokens")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->patchJson($this->url(), ['name' => 'Mine now'])->assertForbidden();

        $this->assertSame('Builder', $this->token->fresh()?->name);
    }

    public function test_a_product_owner_still_cannot_change_human_sends_to_review(): void
    {
        $this->actingAs($this->member('product-owner'))
            ->patchJson($this->url(), ['name' => 'Reviewer', 'human_sends_to_review' => false])
            ->assertForbidden();

        $this->assertSame('Builder', $this->token->fresh()?->name);
    }

    public function test_a_name_is_required_and_bounded(): void
    {
        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($this->dev)->patchJson($this->url(), ['name' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($this->dev)->patchJson($this->url(), [])->assertUnprocessable();
    }

    public function test_a_token_from_another_project_is_not_renamed_here(): void
    {
        $other = Project::factory()->create();
        $other->users()->attach($this->dev->id, ['role' => 'developer']);
        $elsewhere = $this->dev->createToken('Elsewhere', ["project:{$other->id}"])->accessToken;

        $this->actingAs($this->dev)->patchJson($this->url($elsewhere), ['name' => 'Moved'])->assertNotFound();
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
