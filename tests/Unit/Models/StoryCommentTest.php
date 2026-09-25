<?php

namespace Tests\Unit\Models;

use App\Models\StoryComment;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Storage rules for story comments: a comment belongs to its story (and goes
 * with it), while a deleted author leaves the comment behind, authorless.
 */
class StoryCommentTest extends TestCase
{
    use RefreshDatabase;

    private function comment(UserStory $story, User $author, string $body = 'A thought'): StoryComment
    {
        return $story->comments()->create(['user_id' => $author->id, 'body' => $body]);
    }

    public function test_a_story_has_many_comments_with_an_author(): void
    {
        $story = UserStory::factory()->create();
        $author = User::factory()->create();

        $this->comment($story, $author, 'First');
        $this->comment($story, $author, 'Second');

        $this->assertCount(2, $story->comments);
        $this->assertTrue($story->comments->first()->author->is($author));
        $this->assertTrue($story->comments->first()->userStory->is($story));
    }

    public function test_comments_are_deleted_with_their_story(): void
    {
        $story = UserStory::factory()->create();
        $this->comment($story, User::factory()->create());

        $story->delete();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_comment_survives_its_author_being_deleted(): void
    {
        $story = UserStory::factory()->create();
        $author = User::factory()->create();
        $comment = $this->comment($story, $author);

        $author->delete();

        $this->assertDatabaseHas('story_comments', ['id' => $comment->id, 'user_id' => null]);
        $this->assertNull($comment->fresh()->author);
    }

    public function test_a_new_comment_is_not_edited(): void
    {
        $comment = $this->comment(UserStory::factory()->create(), User::factory()->create());

        $this->assertFalse($comment->isEdited());
        $this->assertNull($comment->edited_at);
    }
}
