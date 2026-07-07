<?php

namespace Tests\Unit\Policies;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision-logic tests for SubmissionPolicy. The interesting edges: read is
 * scoped (owner sees all, everyone else only their own), and a submission that
 * has been triaged out of `new` is read-only even for its author.
 */
class SubmissionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_admin_bypasses_every_check(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $submission = Submission::factory()->create();

        $this->assertTrue($admin->can('view', $submission));
        $this->assertTrue($admin->can('update', $submission));
    }

    public function test_non_member_cannot_view_or_create(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->assertFalse($outsider->can('view', $submission));
        // The array form targets SubmissionPolicy::create (a bare Project would
        // resolve ProjectPolicy instead).
        $this->assertFalse($outsider->can('create', [Submission::class, $project]));
    }

    public function test_any_member_can_create(): void
    {
        $project = Project::factory()->create();

        $this->assertTrue($this->member('product-owner', $project)->can('create', [Submission::class, $project]));
        $this->assertTrue($this->member('developer', $project)->can('create', [Submission::class, $project]));
        $this->assertTrue($this->member('stakeholder', $project)->can('create', [Submission::class, $project]));
    }

    public function test_product_owner_sees_every_submission_on_the_project(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $someoneElse = $this->member('stakeholder', $project);

        $othersSubmission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $someoneElse->id,
        ]);

        $this->assertTrue($owner->can('view', $othersSubmission));
    }

    public function test_non_owner_sees_only_their_own_submission(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('stakeholder', $project);
        $other = $this->member('developer', $project);

        $ownSubmission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $author->id,
        ]);

        $this->assertTrue($author->can('view', $ownSubmission));
        // A fellow member who is not the product owner cannot see another's intake.
        $this->assertFalse($other->can('view', $ownSubmission));
    }

    public function test_author_can_update_their_own_new_submission(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('stakeholder', $project);

        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $author->id,
            'status' => SubmissionStatus::NEW,
        ]);

        $this->assertTrue($author->can('update', $submission));
    }

    public function test_a_triaged_submission_is_read_only_even_for_its_author(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('product-owner', $project); // even as owner

        foreach ([SubmissionStatus::PROMOTED, SubmissionStatus::DECLINED] as $status) {
            $submission = Submission::factory()->create([
                'project_id' => $project->id,
                'user_id' => $author->id,
                'status' => $status,
            ]);

            $this->assertFalse(
                $author->can('update', $submission),
                "a {$status} submission must be read-only",
            );
        }
    }

    public function test_a_member_cannot_update_another_members_submission(): void
    {
        $project = Project::factory()->create();
        $author = $this->member('stakeholder', $project);
        $other = $this->member('developer', $project);

        $submission = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $author->id,
            'status' => SubmissionStatus::NEW,
        ]);

        $this->assertFalse($other->can('update', $submission));
    }
}
