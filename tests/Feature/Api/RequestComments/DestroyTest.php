<?php

namespace Tests\Feature\Api\RequestComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;
    use RequestCommentHelpers;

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
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertUnauthorized();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_author_can_delete_their_own_comment(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);
        $keep = $this->commentBy($author, $submission, 'Keep me');

        $this->actingAs($author)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertOk();

        // Only the addressed comment goes.
        $this->assertDatabaseMissing('submission_comments', ['id' => $comment->id]);
        $this->assertDatabaseHas('submission_comments', ['id' => $keep->id]);
    }

    public function test_product_owner_can_delete_any_comment_on_their_project(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertOk();

        $this->assertDatabaseCount('submission_comments', 0);
    }

    public function test_product_owner_can_delete_an_authorless_comment(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);
        $author->delete();

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertOk();

        $this->assertDatabaseCount('submission_comments', 0);
    }

    public function test_admin_can_delete_any_comment(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->admin())
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertOk();

        $this->assertDatabaseCount('submission_comments', 0);
    }

    #[DataProvider('nonModeratorRoles')]
    public function test_other_members_cannot_delete_someone_elses_comment(string $role): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->member($role, $project))
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertForbidden();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_author_removed_from_the_project_can_no_longer_delete(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);
        $project->users()->detach($author->id);

        $this->actingAs($author)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_product_owner_of_another_project_gets_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);
        $foreignOwner = $this->member('product-owner', Project::factory()->create());

        $this->actingAs($foreignOwner)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_product_owner_cannot_reach_a_foreign_comment_through_their_own_project(): void
    {
        $ownProject = Project::factory()->create();
        $ownRequest = $this->request($ownProject);
        $owner = $this->member('product-owner', $ownProject);
        $foreignProject = Project::factory()->create();
        $foreignComment = $this->commentBy($this->member('stakeholder', $foreignProject), $this->request($foreignProject));

        // Own project + own request in the URL, but a comment id from elsewhere:
        // the scoped binding refuses it rather than the owner role applying.
        $this->actingAs($owner)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($ownProject, $ownRequest, $foreignComment)))
            ->assertNotFound();

        $this->assertDatabaseHas('submission_comments', ['id' => $foreignComment->id]);
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->outsider())
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertNotFound();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_agent_token_cannot_delete(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($author, $project))
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertForbidden();

        $this->assertDatabaseCount('submission_comments', 1);
    }

    public function test_deleting_a_missing_comment_is_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);
        $comment->delete();

        $this->actingAs($author)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $comment)))
            ->assertNotFound();
    }
}
