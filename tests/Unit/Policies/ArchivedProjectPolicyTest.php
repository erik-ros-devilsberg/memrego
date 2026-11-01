<?php

namespace Tests\Unit\Policies;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An archived project is read only: every write ability refuses, for admins
 * too, until it is reactivated. Reads and reactivation stay.
 */
class ArchivedProjectPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * One of each thing in a project, and every write ability on it.
     *
     * @return array<string, array{0: string, 1: mixed}>
     */
    private function writes(Project $project, User $user): array
    {
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $user->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $user->id]);
        $roadmap = Roadmap::factory()->create(['project_id' => $project->id]);
        $milestone = Milestone::factory()->create(['roadmap_id' => $roadmap->id]);

        return [
            'project update' => ['update', $project],
            'project delete' => ['delete', $project],
            'definition of done' => ['editDefinitionOfDone', $project],
            'manage members' => ['manageMembers', $project],
            'manage a member' => ['manageMember', [$project, User::factory()->create()]],
            'create a token' => ['createToken', $project],
            'manage tokens' => ['manageProjectTokens', $project],
            'comment' => ['comment', $project],
            'story create' => ['create', [UserStory::class, $project]],
            'story update' => ['update', $story],
            'story delete' => ['delete', $story],
            'story accept' => ['accept', $story],
            'sprint create' => ['create', [Sprint::class, $project]],
            'sprint update' => ['update', $sprint],
            'sprint delete' => ['delete', $sprint],
            'sprint close' => ['close', $sprint],
            'work package create' => ['create', [WorkPackage::class, $sprint]],
            'work package update' => ['update', $workPackage],
            'work package delete' => ['delete', $workPackage],
            'work package assign' => ['assign', [$workPackage, null]],
            'work package reassign' => ['reassign', $workPackage],
            'work package comment' => ['comment', $workPackage],
            'work package status' => ['changeStatus', $workPackage],
            'request create' => ['create', [Submission::class, $project]],
            'request update' => ['update', $submission],
            'request triage' => ['triage', $submission],
            'request move' => ['move', $submission],
            'request delete' => ['delete', $submission],
            'request vote' => ['vote', $submission],
            'requests delete' => ['deleteMany', [Submission::class, $project]],
            'roadmap create' => ['create', [Roadmap::class, $project]],
            'roadmap update' => ['update', $roadmap],
            'roadmap delete' => ['delete', $roadmap],
            'roadmap choose' => ['choose', $roadmap],
            'story comment edit' => ['update', $story->comments()->create(['user_id' => $user->id, 'body' => 'x'])],
            'story comment delete' => ['delete', $story->comments()->first()],
            'request comment edit' => ['update', $submission->comments()->create(['user_id' => $user->id, 'body' => 'x'])],
            'request comment delete' => ['delete', $submission->comments()->first()],
            'roadmap comment edit' => ['update', $roadmap->comments()->create(['user_id' => $user->id, 'body' => 'x'])],
            'roadmap comment delete' => ['delete', $roadmap->comments()->first()],
            'milestone comment edit' => ['update', $milestone->comments()->create(['user_id' => $user->id, 'body' => 'x'])],
            'milestone comment delete' => ['delete', $milestone->comments()->first()],
            'work package comment delete' => ['delete', $workPackage->comments()->create(['user_id' => $user->id, 'body' => 'x'])],
        ];
    }

    public function test_every_write_is_allowed_on_an_active_project(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $admin = User::factory()->create(['is_admin' => true]);

        foreach ($this->writes($project, $owner) as $name => [$ability, $arguments]) {
            $this->assertTrue($owner->can($ability, $arguments) || $admin->can($ability, $arguments), "{$name} is refused on an active project");
        }
    }

    public function test_every_write_is_refused_on_an_archived_project_admins_included(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $admin = User::factory()->create(['is_admin' => true]);
        $writes = $this->writes($project, $owner);
        $project->update(['status' => 'archived']);

        foreach ($writes as $name => [$ability, $arguments]) {
            $arguments = $this->fresh($arguments);
            $this->assertFalse($owner->can($ability, $arguments), "the product owner may still {$name}");
            $this->assertFalse($admin->can($ability, $arguments), "an admin may still {$name}");
        }
    }

    public function test_a_request_cannot_move_into_an_archived_project(): void
    {
        $project = Project::factory()->create();
        $archived = Project::factory()->create(['status' => 'archived']);
        $owner = $this->member('product-owner', $project);
        $this->member('product-owner', $archived);
        $submission = Submission::factory()->create(['project_id' => $project->id]);

        $this->assertFalse($owner->can('move', [$submission, $archived]));
        $this->assertFalse(User::factory()->create(['is_admin' => true])->can('move', [$submission, $archived]));
    }

    public function test_reads_still_work_on_an_archived_project(): void
    {
        $project = Project::factory()->create(['status' => 'archived']);
        $stakeholder = $this->member('stakeholder', $project);
        $developer = $this->member('developer', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);

        $this->assertTrue($stakeholder->can('view', $project));
        $this->assertTrue($stakeholder->can('view', $story));
        $this->assertTrue($stakeholder->can('viewMembers', $project));
        $this->assertTrue($stakeholder->can('viewRoadmaps', [Roadmap::class, $project]));
        $this->assertTrue($developer->can('viewSprints', [Sprint::class, $project]));
        $this->assertTrue($developer->can('view', $sprint));
        $this->assertTrue($developer->can('viewTokens', $project));
    }

    public function test_a_product_owner_or_an_admin_reactivates_it(): void
    {
        $project = Project::factory()->create(['status' => 'archived']);

        $this->assertTrue($this->member('product-owner', $project)->can('reactivate', $project));
        $this->assertTrue(User::factory()->create(['is_admin' => true])->can('reactivate', $project));
        $this->assertFalse($this->member('developer', $project)->can('reactivate', $project));
        $this->assertFalse($this->member('stakeholder', $project)->can('reactivate', $project));
    }

    public function test_writes_work_again_after_reactivation(): void
    {
        $project = Project::factory()->create(['status' => 'archived']);
        $owner = $this->member('product-owner', $project);
        $this->assertFalse($owner->can('update', $project));

        $project->update(['status' => 'active']);

        $this->assertTrue($owner->can('update', $project));
        $this->assertTrue($owner->can('create', [UserStory::class, $project]));
    }

    /**
     * The arguments reloaded, so each sees its project archived.
     */
    private function fresh(mixed $arguments): mixed
    {
        if (is_array($arguments)) {
            return array_map(fn ($argument) => $this->fresh($argument), $arguments);
        }

        return is_object($arguments) && method_exists($arguments, 'fresh') ? $arguments->fresh() : $arguments;
    }
}
