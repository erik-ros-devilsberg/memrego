<?php

namespace Tests\Feature\Api\RoadmapComments;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Deleting is the author's, or a moderator's: the project's product owner or
 * an admin.
 */
class DestroyTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapCommentHelpers;

    #[DataProvider('owners')]
    public function test_the_author_deletes_and_gets_the_roadmap_with_the_new_count(string $type): void
    {
        $author = $this->member('stakeholder');
        $comment = $this->commentBy($author, $type);

        $this->actingAs($author)
            ->deleteJson($this->url($type, $comment))
            ->assertOk()
            ->assertJsonPath($this->countPath($type), 0);

        $this->assertSame(0, $this->owner($type)->comments()->count());
    }

    #[DataProvider('owners')]
    public function test_a_product_owner_and_an_admin_moderate(string $type): void
    {
        $author = $this->member('stakeholder');

        $this->actingAs($this->member('product-owner'))->deleteJson($this->url($type, $this->commentBy($author, $type)))->assertOk();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->deleteJson($this->url($type, $this->commentBy($author, $type)))->assertOk();
    }

    #[DataProvider('owners')]
    public function test_a_developer_may_not_delete_someone_elses_comment(string $type): void
    {
        $comment = $this->commentBy($this->member('stakeholder'), $type);

        $this->actingAs($this->member('developer'))->deleteJson($this->url($type, $comment))->assertForbidden();

        $this->assertNotNull($comment->fresh());
    }

    #[DataProvider('owners')]
    public function test_comments_go_with_their_owner(string $type): void
    {
        $this->commentBy($this->member('developer'), $type);

        $this->roadmap->delete();

        $this->assertDatabaseCount('roadmap_comments', 0);
        $this->assertDatabaseCount('milestone_comments', 0);
    }

    #[DataProvider('owners')]
    public function test_a_comment_survives_its_author_being_deleted(string $type): void
    {
        $author = $this->member('developer');
        $comment = $this->commentBy($author, $type);

        $author->delete();

        $this->assertNull($comment->fresh()->user_id);
    }
}
