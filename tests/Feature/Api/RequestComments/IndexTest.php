<?php

namespace Tests\Feature\Api\RequestComments;

use App\Models\Project;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;
    use RequestCommentHelpers;

    public function test_unauthenticated_cannot_list_comments(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);

        $this->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertUnauthorized();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);

        $this->actingAs($this->outsider())
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertNotFound();
    }

    public function test_agent_token_is_rejected(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('stakeholder', $project);

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($member, $project))
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertForbidden();
    }

    public function test_request_from_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $foreignRequest = $this->request(Project::factory()->create());
        $member = $this->member('stakeholder', $project);

        $this->actingAs($member)
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $foreignRequest)))
            ->assertNotFound();
    }

    public function test_member_lists_comments_newest_first_with_author_and_flags(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $viewer = $this->member('stakeholder', $project);
        $other = $this->member('developer', $project);

        $this->travelTo(now()->subMinutes(10));
        $older = $this->commentBy($viewer, $submission, 'Older');
        $this->travelBack();
        $newer = $this->commentBy($other, $submission, 'Newer');

        $response = $this->actingAs($viewer)
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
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
        $submission = $this->request($project);
        $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->member('product-owner', $project))
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', true);
    }

    public function test_comment_of_a_deleted_author_has_null_author(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $author = $this->member('stakeholder', $project);
        $this->commentBy($author, $submission);
        $author->delete();

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->assertJsonPath('data.0.author', null);
    }

    public function test_comments_posted_in_the_same_second_are_newest_first_by_id(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('stakeholder', $project);

        $this->freezeTime();
        $first = $this->commentBy($member, $submission, 'First');
        $second = $this->commentBy($member, $submission, 'Second');
        $third = $this->commentBy($member, $submission, 'Third');

        $ids = $this->actingAs($member)
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$third->id, $second->id, $first->id], $ids);
    }

    public function test_listing_does_not_lazy_load_authors_or_requests(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $viewer = $this->member('product-owner', $project);
        foreach (['stakeholder', 'developer', 'stakeholder'] as $role) {
            $this->commentBy($this->member($role, $project), $submission);
        }

        // Any lazy relation load (author, request, project) throws, so this pins
        // the eager loading the index relies on.
        Model::preventLazyLoading();

        try {
            $this->actingAs($viewer)
                ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
                ->assertOk()
                ->assertJsonCount(3, 'data');
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_admin_can_list_without_membership_and_may_delete_but_not_edit(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $this->commentBy($this->member('stakeholder', $project), $submission);

        $this->actingAs($this->admin())
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->assertJsonPath('data.0.can.update', false)
            ->assertJsonPath('data.0.can.delete', true);
    }

    public function test_comments_on_a_declined_request_are_still_listed(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id, 'status' => 'declined']);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $submission);

        $this->actingAs($member)
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_only_this_requests_comments_are_listed(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $otherRequest = $this->request($project);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $submission);
        $this->commentBy($member, $otherRequest);

        $this->actingAs($member)
            ->getJson(route('api.projects.submissions.comments.index', $this->params($project, $submission)))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
