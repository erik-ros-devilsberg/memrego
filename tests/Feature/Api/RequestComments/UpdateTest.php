<?php

namespace Tests\Feature\Api\RequestComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RefreshDatabase;
    use RequestCommentHelpers;

    public static function nonAuthorRoles(): array
    {
        return [
            'product-owner' => ['product-owner'],
            'developer' => ['developer'],
            'stakeholder' => ['stakeholder'],
        ];
    }

    public static function invalidBodies(): array
    {
        return [
            'missing' => [[]],
            'whitespace only' => [['body' => '  ']],
            'over 2000 characters' => [['body' => str_repeat('a', 2001)]],
        ];
    }

    public function test_unauthenticated_cannot_edit(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertUnauthorized();
    }

    public function test_author_can_edit_and_the_comment_is_marked_edited(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission, 'Original');
        $createdAt = $comment->created_at->toIso8601String();

        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => '  Changed  '])
            ->assertOk()
            ->assertJsonPath('data.id', $comment->id)
            ->assertJsonPath('data.body', 'Changed')
            ->assertJsonPath('data.author.id', $author->id)
            ->assertJsonPath('data.edited', true);

        $fresh = $comment->fresh();
        $this->assertNotNull($fresh->edited_at);
        // Editing never moves the comment in the newest-first order.
        $this->assertSame($createdAt, $fresh->created_at->toIso8601String());
    }

    #[DataProvider('nonAuthorRoles')]
    public function test_no_other_member_can_edit_someone_elses_comment(string $role): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission, 'Original');

        $this->actingAs($this->member($role, $project))
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertForbidden();

        $this->assertSame('Original', $comment->fresh()->body);
    }

    public function test_admin_cannot_edit_someone_elses_comment(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission, 'Original');

        $this->actingAs($this->admin())
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertForbidden();

        $this->assertSame('Original', $comment->fresh()->body);
    }

    public function test_authorless_comment_cannot_be_edited(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission, 'Original');
        $author->delete();

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertForbidden();
    }

    public function test_author_removed_from_the_project_can_no_longer_edit(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission, 'Original');
        $project->users()->detach($author->id);

        // Losing membership means losing sight of the project: 404, not 403.
        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertNotFound();

        $this->assertSame('Original', $comment->fresh()->body);
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $comment = $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->outsider())
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertNotFound();
    }

    public function test_comment_from_another_request_is_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $otherRequest = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $otherRequest);

        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertNotFound();
    }

    public function test_request_from_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $foreignProject = Project::factory()->create();
        $foreignRequest = $this->request($foreignProject);
        // The author belongs to both projects, so only the URL mismatch can block them.
        $author = $this->member('stakeholder', $project);
        $foreignProject->users()->attach($author->id, ['role' => 'stakeholder']);
        $comment = $this->commentBy($author, $foreignRequest, 'Original');

        // The author's own comment, but addressed through the wrong project's URL.
        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $foreignRequest, $comment)), ['body' => 'Changed'])
            ->assertNotFound();

        $this->assertSame('Original', $comment->fresh()->body);
    }

    public function test_agent_token_cannot_edit(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($author, $project))
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), ['body' => 'Changed'])
            ->assertForbidden();
    }

    public function test_only_the_body_can_be_changed(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $otherRequest = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $other = $this->member('developer', $project);
        $comment = $this->commentBy($author, $submission, 'Original');

        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), [
                'body' => 'Changed',
                'user_id' => $other->id,
                'submission_id' => $otherRequest->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('submission_comments', [
            'id' => $comment->id,
            'body' => 'Changed',
            'user_id' => $author->id,
            'submission_id' => $submission->id,
        ]);
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_body_is_rejected_and_nothing_changes(array $payload): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $submission, 'Original');

        $this->actingAs($author)
            ->patchJson(route('api.projects.submissions.comments.update', $this->params($project, $submission, $comment)), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertSame('Original', $comment->fresh()->body);
        $this->assertNull($comment->fresh()->edited_at);
    }
}
