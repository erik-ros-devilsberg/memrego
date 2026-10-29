<?php

namespace Tests\Feature\Api\RequestComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A request row carries its `comment_count` wherever it is returned, and a
 * comment write returns the request row so the SPA applies the new count.
 */
class CommentCountTest extends TestCase
{
    use RefreshDatabase;
    use RequestCommentHelpers;

    public function test_the_request_list_and_show_carry_the_comment_count(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('developer', $project);
        $this->commentBy($member, $submission);
        $this->commentBy($member, $submission);

        $this->actingAs($member)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertJsonPath('data.0.comment_count', 2);
        $this->actingAs($member)->getJson("/api/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertJsonPath('data.comment_count', 2);
    }

    public function test_adding_and_deleting_return_the_request_with_its_new_count(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('developer', $project);

        $added = $this->actingAs($member)
            ->postJson(route('api.projects.submissions.comments.store', $this->params($project, $submission)), ['body' => 'Hi'])
            ->assertCreated()
            ->assertJsonPath('request.id', $submission->id)
            ->assertJsonPath('request.comment_count', 1);

        $this->actingAs($member)
            ->deleteJson(route('api.projects.submissions.comments.destroy', $this->params($project, $submission, $submission->comments()->find($added->json('data.id')))))
            ->assertOk()
            ->assertJsonPath('request.comment_count', 0);
    }

    public function test_a_vote_keeps_the_comment_count(): void
    {
        $project = Project::factory()->create();
        $submission = $this->request($project);
        $member = $this->member('developer', $project);
        $this->commentBy($member, $submission);

        $this->actingAs($member)->putJson(route('api.projects.submissions.vote', [$project, $submission]), ['direction' => 'up'])
            ->assertJsonPath('data.comment_count', 1);
    }
}
