<?php

namespace Tests\Feature\Api\StoryComments;

use App\Models\Project;
use App\Models\UserStory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;
    use StoryCommentHelpers;

    public function test_unauthenticated_cannot_list_comments(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertUnauthorized();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);

        $this->actingAs($this->outsider())
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertNotFound();
    }

    public function test_agent_token_is_rejected(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($member, $project))
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertForbidden();
    }

    public function test_story_from_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $foreignStory = $this->story(Project::factory()->create());
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $foreignStory)))
            ->assertNotFound();
    }

    public function test_member_lists_comments_newest_first_with_author_and_flags(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $viewer = $this->member('stakeholder', $project);
        $other = $this->member('developer', $project);

        $this->travelTo(now()->subMinutes(10));
        $older = $this->commentBy($viewer, $story, 'Older');
        $this->travelBack();
        $newer = $this->commentBy($other, $story, 'Newer');

        $response = $this->actingAs($viewer)
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $response->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.body', 'Newer')
            ->assertJsonPath('data.0.author.id', $other->id)
            ->assertJsonPath('data.0.author.name', $other->name)
            ->assertJsonPath('data.0.edited', false)
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', false)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.1.can.update', true)
            ->assertJsonPath('data.1.can.delete', true);
    }

    public function test_product_owner_sees_delete_but_not_update_on_others_comments(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->member('product-owner', $project))
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', true);
    }

    public function test_comment_of_a_deleted_author_has_null_author(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $author = $this->member('stakeholder', $project);
        $this->commentBy($author, $story);
        $author->delete();

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonPath('data.0.author', null);
    }

    public function test_comments_posted_in_the_same_second_are_newest_first_by_id(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);

        $this->freezeTime();
        $first = $this->commentBy($member, $story, 'First');
        $second = $this->commentBy($member, $story, 'Second');
        $third = $this->commentBy($member, $story, 'Third');

        $ids = $this->actingAs($member)
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$third->id, $second->id, $first->id], $ids);
    }

    public function test_listing_does_not_lazy_load_authors_or_stories(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $viewer = $this->member('product-owner', $project);
        foreach (['stakeholder', 'developer', 'stakeholder'] as $role) {
            $this->commentBy($this->member($role, $project), $story);
        }

        // Any lazy relation load (author, story, project) throws, so this pins
        // the eager loading the index relies on.
        Model::preventLazyLoading();

        try {
            $this->actingAs($viewer)
                ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
                ->assertOk()
                ->assertJsonCount(3, 'data');
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_admin_can_list_without_membership_and_may_delete_but_not_edit(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $this->commentBy($this->member('stakeholder', $project), $story);

        $this->actingAs($this->admin())
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', true);
    }

    public function test_comments_on_an_archived_story_are_still_listed(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => 'archived']);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $story);

        $this->actingAs($member)
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_only_this_storys_comments_are_listed(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $otherStory = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $story);
        $this->commentBy($member, $otherStory);

        $this->actingAs($member)
            ->getJson(route('api.projects.stories.comments.index', $this->params($project, $story)))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
