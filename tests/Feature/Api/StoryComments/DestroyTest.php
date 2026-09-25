<?php

namespace Tests\Feature\Api\StoryComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;
    use StoryCommentHelpers;

    public static function nonModeratorRoles(): array
    {
        return [
            'developer' => ['developer'],
            'stakeholder' => ['stakeholder'],
        ];
    }

    public function test_unauthenticated_cannot_delete(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);

        $this->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertUnauthorized();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_author_can_delete_their_own_comment(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $story);
        $keep = $this->commentBy($author, $story, 'Keep me');

        $this->actingAs($author)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNoContent();

        // Only the addressed comment goes.
        $this->assertDatabaseMissing('story_comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('story_comments', ['id' => $keep->id]);
    }

    public function test_product_owner_can_delete_any_comment_on_their_project(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNoContent();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_product_owner_can_delete_an_authorless_comment(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $story);
        $author->delete();

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNoContent();

        $this->assertDatabaseCount('story_comments', 0);
    }

    public function test_admin_can_delete_any_comment(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->admin())
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNoContent();

        $this->assertDatabaseCount('story_comments', 0);
    }

    #[DataProvider('nonModeratorRoles')]
    public function test_other_members_cannot_delete_someone_elses_comment(string $role): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->member($role, $project))
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertForbidden();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_author_removed_from_the_project_can_no_longer_delete(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $story);
        $project->users()->detach($author->id);

        $this->actingAs($author)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_product_owner_of_another_project_gets_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);
        $foreignOwner = $this->member('product-owner', Project::factory()->create());

        $this->actingAs($foreignOwner)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_product_owner_cannot_reach_a_foreign_comment_through_their_own_project(): void
    {
        $ownProject = Project::factory()->create();
        $ownStory = $this->story($ownProject);
        $owner = $this->member('product-owner', $ownProject);
        $foreignProject = Project::factory()->create();
        $foreignComment = $this->commentBy($this->member('stakeholder', $foreignProject), $this->story($foreignProject));

        // Own project + own story in the URL, but a comment id from elsewhere:
        // the scoped binding refuses it rather than the owner role applying.
        $this->actingAs($owner)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($ownProject, $ownStory, $foreignComment)))
            ->assertNotFound();

        $this->assertDatabaseHas('story_comments', ['id' => $foreignComment->id]);
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->outsider())
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_agent_token_cannot_delete(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $story);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($author, $project))
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertForbidden();

        $this->assertDatabaseCount('story_comments', 1);
    }

    public function test_deleting_a_missing_comment_is_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $story);
        $comment->delete();

        $this->actingAs($author)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story, $comment)))
            ->assertNotFound();
    }
}
