<?php

namespace Tests\Feature\Api\StoryComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;
    use StoryCommentHelpers;

    public static function memberRoles(): array
    {
        return [
            'stakeholder' => ['stakeholder'],
            'developer' => ['developer'],
            'product-owner' => ['product-owner'],
        ];
    }

    public static function invalidBodies(): array
    {
        return [
            'missing' => [[]],
            'empty' => [['body' => '']],
            'whitespace only' => [['body' => "   \n  "]],
            'not a string' => [['body' => ['an', 'array']]],
            'over 2000 characters' => [['body' => str_repeat('a', 2001)]],
        ];
    }

    public function test_unauthenticated_cannot_comment(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'Hi'])
            ->assertUnauthorized();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->outsider())
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'Hi'])
            ->assertNotFound();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_story_from_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $foreignStory = $this->story(Project::factory()->create());
        $member = $this->member('stakeholder', $project);

        // A member of project A cannot reach project B's story through A's URL.
        $this->actingAs($member)
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $foreignStory)), ['body' => 'Hi'])
            ->assertNotFound();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_agent_token_cannot_comment(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        // Commenting lives on the session-only human surface; there is no agent route.
        $this->withHeader('Authorization', 'Bearer '.$this->bearer($member, $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'Hi'])
            ->assertForbidden();

        $this->assertDatabaseCount('story_comments', 0);
    }

    #[DataProvider('memberRoles')]
    public function test_every_member_role_can_comment(string $role): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member($role, $project);

        $this->actingAs($member)
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => "From {$role}"])
            ->assertCreated()
            ->assertJsonPath('data.body', "From {$role}")
            ->assertJsonPath('data.author.id', $member->id)
            ->assertJsonPath('data.author.name', $member->name)
            ->assertJsonPath('data.edited', false)
            ->assertJsonPath('data.edited_at', null)
            ->assertJsonPath('data.can.update', true)
            ->assertJsonPath('data.can.delete', true);

        $this->assertDatabaseHas('story_comments', [
            'user_story_id' => $story->id,
            'user_id' => $member->id,
            'body' => "From {$role}",
        ]);
    }

    public function test_admin_can_comment_without_membership(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->admin())
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'Admin note'])
            ->assertCreated();
    }

    public function test_comment_is_always_attributed_to_the_caller(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $caller = $this->member('stakeholder', $project);
        $victim = $this->member('product-owner', $project);
        $otherStory = $this->story($project);

        // Spoofed author, story, and edited stamp are ignored — only `body` is accepted.
        $this->actingAs($caller)
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), [
                'body' => 'Mine',
                'user_id' => $victim->id,
                'user_story_id' => $otherStory->id,
                'edited_at' => now()->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.author.id', $caller->id)
            ->assertJsonPath('data.edited', false);

        $this->assertDatabaseHas('story_comments', [
            'user_story_id' => $story->id,
            'user_id' => $caller->id,
            'edited_at' => null,
        ]);
    }

    public function test_body_is_trimmed(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => "  Line one\nLine two  "])
            ->assertCreated()
            ->assertJsonPath('data.body', "Line one\nLine two");
    }

    public function test_body_is_stored_verbatim_not_sanitised(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $markup = '<script>alert(1)</script> & <b>bold</b>';

        // Plain text in, plain text out: escaping is the renderer's job, so the
        // API must not mangle what the author typed.
        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => $markup])
            ->assertCreated()
            ->assertJsonPath('data.body', $markup);
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_body_is_rejected(array $payload): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_body_of_exactly_2000_characters_is_accepted(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => str_repeat('a', 2000)])
            ->assertCreated();
    }

    public function test_limit_counts_characters_not_bytes(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        // 2000 multibyte characters is 6000 bytes; the limit is on characters.
        $this->actingAs($this->member('stakeholder', $project))
            ->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => str_repeat('€', 2000)])
            ->assertCreated();
    }
}
