<?php

namespace Tests\Unit\Models;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DB-backed tests for the model relationships, scopes, and the `belongsToProject`
 * helper — the wiring feature tests exercise only incidentally. Factories supply
 * all state; each test pins one edge (custom pivot table, custom foreign key, the
 * admin branch of a scope, the unknown-slug branch of a lookup).
 */
class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_user_pivot_carries_the_role(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'product-owner']);

        $this->assertSame('product-owner', $project->users()->first()->pivot->role);
        $this->assertTrue($user->projects->contains($project));
    }

    public function test_project_has_many_stories_sprints_and_submissions(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id]);

        $this->assertTrue($project->stories->contains($story));
        $this->assertTrue($project->sprints->contains($sprint));
        $this->assertTrue($project->submissions->contains($submission));
    }

    public function test_sprint_belongs_to_its_project(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);

        $this->assertTrue($sprint->project->is($project));
    }

    public function test_a_story_has_one_sprint_and_a_sprint_many_stories(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        $sprint->stories()->save($story);

        $this->assertTrue($sprint->stories->contains($story));
        $this->assertTrue($story->fresh()->sprint->is($sprint));
        $this->assertNull(UserStory::factory()->create(['project_id' => $project->id])->sprint);
    }

    public function test_deleting_a_sprint_leaves_its_stories_without_one(): void
    {
        $sprint = Sprint::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $sprint->project_id, 'sprint_id' => $sprint->id]);

        $sprint->delete();

        $this->assertNull($story->fresh()->sprint_id);
    }

    public function test_sprint_shaped_by_and_approved_by_resolve_the_right_users(): void
    {
        $shaper = User::factory()->create();
        $approver = User::factory()->create();
        $sprint = Sprint::factory()->create([
            'shaped_by' => $shaper->id,
            'approved_by' => $approver->id,
        ]);

        $this->assertTrue($sprint->shapedBy->is($shaper));
        $this->assertTrue($sprint->approvedBy->is($approver));
    }

    public function test_submission_belongs_to_its_project_and_submitter(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $user->id,
        ]);

        $this->assertTrue($submission->project->is($project));
        $this->assertTrue($submission->submitter->is($user));
    }

    public function test_submission_links_to_its_covering_story_in_both_directions(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $story->id,
        ]);

        $this->assertTrue($submission->userStory->is($story));
        $this->assertTrue($story->submissions->contains($submission));
    }

    public function test_a_submission_has_no_covering_story_by_default(): void
    {
        $submission = Submission::factory()->create();

        $this->assertNull($submission->user_story_id);
        $this->assertNull($submission->userStory);
    }

    public function test_hard_deleting_the_covering_story_keeps_the_submission(): void
    {
        // The ask must outlive the answer: deleting the story clears the link
        // but never takes the record of what someone asked for with it.
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $story->id,
        ]);

        $story->delete();

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'user_story_id' => null,
        ]);
    }

    public function test_archiving_the_covering_story_keeps_the_link(): void
    {
        // Archiving is what the destroy endpoint actually does, and it leaves the
        // row in place — so the submission still points at its answer.
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $story->id,
        ]);

        $story->update(['status' => UserStoryStatus::ARCHIVED]);

        $this->assertSame($story->id, $submission->fresh()->user_story_id);
    }

    public function test_user_story_belongs_to_its_project_and_creator(): void
    {
        $creator = User::factory()->create();
        $project = Project::factory()->create();
        $story = UserStory::factory()->create([
            'project_id' => $project->id,
            'created_by' => $creator->id,
        ]);

        $this->assertTrue($story->project->is($project));
        $this->assertTrue($story->creator->is($creator));
    }

    public function test_visible_to_scope_limits_a_member_to_their_projects_stories(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $ownProject = Project::factory()->create();
        $ownProject->users()->attach($member->id, ['role' => 'developer']);

        $mine = UserStory::factory()->create(['project_id' => $ownProject->id]);
        $foreign = UserStory::factory()->create(); // a project the member is not on

        $visible = UserStory::query()->visibleTo($member)->pluck('id')->all();

        $this->assertContains($mine->id, $visible);
        $this->assertNotContains($foreign->id, $visible);
    }

    public function test_visible_to_scope_lets_an_admin_see_every_story(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $storyA = UserStory::factory()->create();
        $storyB = UserStory::factory()->create();

        $visible = UserStory::query()->visibleTo($admin)->pluck('id')->all();

        $this->assertContains($storyA->id, $visible);
        $this->assertContains($storyB->id, $visible);
    }

    public function test_belongs_to_project_matches_by_model_and_by_slug(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);

        $this->assertTrue($user->belongsToProject($project));
        $this->assertTrue($user->belongsToProject($project->slug));
    }

    public function test_belongs_to_project_is_false_for_a_foreign_or_unknown_project(): void
    {
        $user = User::factory()->create();
        $foreign = Project::factory()->create(); // user not attached

        $this->assertFalse($user->belongsToProject($foreign));
        $this->assertFalse($user->belongsToProject($foreign->slug));
        $this->assertFalse($user->belongsToProject('no-such-project-slug'));
    }
}
