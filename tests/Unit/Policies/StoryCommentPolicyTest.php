<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\StoryComment;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Decision logic for StoryCommentPolicy. Editing is the author's alone — not even
 * an admin may put words in someone's mouth. Deleting is the author's, or a
 * moderator's: the project's product-owner, or an admin.
 */
class StoryCommentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function commentBy(User $author, Project $project): StoryComment
    {
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        return $story->comments()->create(['user_id' => $author->id, 'body' => 'A thought']);
    }

    public function test_author_can_update_and_delete_their_own_comment(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $project);

        $this->assertTrue($author->can('update', $comment));
        $this->assertTrue($author->can('delete', $comment));
    }

    public function test_admin_can_delete_but_not_update_someone_elses_comment(): void
    {
        $project = Project::factory()->create();
        $comment = $this->commentBy($this->member('stakeholder', $project), $project);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertTrue($admin->can('delete', $comment));
        $this->assertFalse($admin->can('update', $comment));
    }

    public function test_product_owner_can_delete_but_not_update_someone_elses_comment(): void
    {
        $project = Project::factory()->create();
        $comment = $this->commentBy($this->member('stakeholder', $project), $project);
        $owner = $this->member('product-owner', $project);

        $this->assertTrue($owner->can('delete', $comment));
        $this->assertFalse($owner->can('update', $comment));
    }

    public static function nonModeratorRoles(): array
    {
        return [
            'developer' => ['developer'],
            'stakeholder' => ['stakeholder'],
        ];
    }

    #[DataProvider('nonModeratorRoles')]
    public function test_other_members_cannot_touch_someone_elses_comment(string $role): void
    {
        $project = Project::factory()->create();
        $comment = $this->commentBy($this->member('stakeholder', $project), $project);
        $other = $this->member($role, $project);

        $this->assertFalse($other->can('update', $comment));
        $this->assertFalse($other->can('delete', $comment));
    }

    public function test_non_member_can_do_nothing(): void
    {
        $project = Project::factory()->create();
        $comment = $this->commentBy($this->member('stakeholder', $project), $project);
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('update', $comment));
        $this->assertFalse($outsider->can('delete', $comment));
    }

    public function test_admin_can_edit_their_own_comment(): void
    {
        $project = Project::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $comment = $this->commentBy($admin, $project);

        // Being admin neither grants nor removes the author's own edit right.
        $this->assertTrue($admin->can('update', $comment));
    }

    public function test_product_owner_of_another_project_cannot_delete(): void
    {
        $project = Project::factory()->create();
        $comment = $this->commentBy($this->member('stakeholder', $project), $project);
        $foreignOwner = $this->member('product-owner', Project::factory()->create());

        $this->assertFalse($foreignOwner->can('delete', $comment));
    }

    public function test_authorless_comment_can_only_be_moderated(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('stakeholder', $project);
        $comment = $this->commentBy($author, $project);
        $author->delete();
        $comment->refresh();

        $this->assertFalse($this->member('stakeholder', $project)->can('update', $comment));
        $this->assertTrue($this->member('product-owner', $project)->can('delete', $comment));
    }
}
