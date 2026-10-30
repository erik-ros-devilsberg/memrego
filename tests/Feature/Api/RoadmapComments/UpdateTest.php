<?php

namespace Tests\Feature\Api\RoadmapComments;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Editing is the author's alone, with no admin bypass.
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapCommentHelpers;

    #[DataProvider('owners')]
    public function test_the_author_edits_their_comment(string $type): void
    {
        $author = $this->member('stakeholder');
        $comment = $this->commentBy($author, $type);

        $this->actingAs($author)
            ->patchJson($this->url($type, $comment), ['body' => 'Sharper'])
            ->assertOk()
            ->assertJsonPath('data.body', 'Sharper')
            ->assertJsonPath('data.edited', true)
            ->assertJsonPath('roadmap.id', $this->roadmap->id);
    }

    #[DataProvider('owners')]
    public function test_nobody_else_edits_it_not_even_an_admin(string $type): void
    {
        $comment = $this->commentBy($this->member('stakeholder'), $type);

        $this->actingAs($this->member('product-owner'))->patchJson($this->url($type, $comment), ['body' => 'Mine'])->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->patchJson($this->url($type, $comment), ['body' => 'Mine'])->assertForbidden();

        $this->assertSame('A thought', $comment->fresh()->body);
    }

    public function test_a_comment_from_another_milestone_is_404(): void
    {
        $author = $this->member('developer');
        $other = $this->roadmap->milestones()->create(['position' => 9, 'title' => 'Other']);
        $comment = $other->comments()->create(['user_id' => $author->id, 'body' => 'Elsewhere']);

        $this->actingAs($author)->patchJson($this->url('milestone', $comment), ['body' => 'Mine'])->assertNotFound();
    }
}
