<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\SubmissionVote;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A request outlives its submitter: deleting the account nulls the submitter
 * and keeps the request, its images and its story link. The account's votes
 * go with it.
 */
class DeletedSubmitterTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_a_deleted_submitter_leaves_the_request_its_images_and_its_story_link(): void
    {
        $project = Project::factory()->create();
        $submitter = $this->member('stakeholder', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id, 'user_id' => $submitter->id, 'user_story_id' => $story->id,
        ]);
        $image = SubmissionImage::create(['submission_id' => $submission->id, 'path' => 'x.webp', 'width' => 1, 'height' => 1, 'size' => 1]);

        $submitter->delete();

        $submission->refresh();
        $this->assertNull($submission->user_id);
        $this->assertSame($story->id, $submission->user_story_id);
        $this->assertModelExists($image);
    }

    public function test_the_request_row_names_no_submitter(): void
    {
        $project = Project::factory()->create();
        $submitter = $this->member('stakeholder', $project);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $submitter->id]);
        $viewer = $this->member('developer', $project);
        $submitter->delete();

        $this->actingAs($viewer)->getJson("/api/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.filed_by', null)
            ->assertJsonPath('data.can.update', false);
        $this->actingAs($viewer)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.filed_by', null);
    }

    public function test_only_the_product_owner_edits_a_request_without_a_submitter(): void
    {
        $project = Project::factory()->create();
        $submitter = $this->member('stakeholder', $project);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $submitter->id]);
        $developer = $this->member('developer', $project);
        $owner = $this->member('product-owner', $project);
        $submitter->delete();
        $url = "/api/projects/{$project->slug}/submissions/{$submission->id}";

        $this->actingAs($developer)->patchJson($url, ['title' => 'Nope'])->assertForbidden();
        $this->actingAs($owner)->patchJson($url, ['title' => 'Kept up'])->assertOk();
    }

    public function test_the_agent_reads_a_request_without_a_submitter(): void
    {
        $project = Project::factory()->create();
        $submitter = $this->member('stakeholder', $project);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $submitter->id]);
        $token = AgentToken::mint($this->member('developer', $project), 'agent', [$project])->plainTextToken;
        $submitter->delete();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.user_id', null);
    }

    public function test_the_accounts_votes_go_with_it(): void
    {
        $project = Project::factory()->create();
        $voter = $this->member('stakeholder', $project);
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        SubmissionVote::create(['submission_id' => $submission->id, 'user_id' => $voter->id, 'value' => SubmissionVote::UP]);

        $voter->delete();

        $this->assertSame(0, SubmissionVote::where('submission_id', $submission->id)->count());
    }
}
