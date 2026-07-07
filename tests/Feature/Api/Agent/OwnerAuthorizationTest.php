<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint: Agent Surface Authorizes as the Owner.
 *
 * The agent surface must judge every request by the token owner's LIVE project
 * role — the same policies the human surface uses — not by the token ability
 * alone. These pin the seams: a non-member owner is blind to the project (404,
 * don't leak), an in-project role that forbids an action is refused (403), and
 * changing the owner's role propagates with no token reissue.
 */
class OwnerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function owner(Project $project, ?string $role): User
    {
        $owner = User::factory()->create();

        if ($role !== null) {
            $project->users()->attach($owner->id, ['role' => $role]);
        }

        return $owner;
    }

    private function tokenFor(User $owner, string $ability): string
    {
        return $owner->createToken('agent', [$ability])->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    // --- reads require the owner to reach the project (404, don't leak) -------

    public function test_read_by_a_non_member_owner_is_404(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        // Valid ability, but the owner holds no role on the project.
        $owner = $this->owner($project, null);
        $token = $this->tokenFor($owner, "project:{$project->slug}:stories:read");

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(404);
    }

    public function test_write_by_a_non_member_owner_is_404(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project, null);
        $token = $this->tokenFor($owner, "project:{$project->slug}:stories:write");

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'blocked', 'title' => 'Blocked',
            ])
            ->assertStatus(404);
    }

    // --- in-project role governs what the agent may do (403) ------------------

    public function test_developer_owner_cannot_author_the_backlog(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project, 'developer');
        $token = $this->tokenFor($owner, "project:{$project->slug}:stories:write");

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'dev-story', 'title' => 'Dev story',
            ])
            ->assertStatus(403);
    }

    public function test_stakeholder_owner_is_read_only_on_stories(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $owner = $this->owner($project, 'stakeholder');
        // A single wildcard token clears the ability gate, so the outcome is
        // decided purely by the owner's role — not by which ability the token
        // happens to carry.
        $token = $this->tokenFor($owner, '*');

        // Can read (a member).
        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories/{$story->slug}")
            ->assertStatus(200);

        // Cannot write (stakeholder role).
        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'nope', 'title' => 'Nope',
            ])
            ->assertStatus(403);
    }

    public function test_developer_owner_may_update_a_sprint_but_not_create_one(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $owner = $this->owner($project, 'developer');
        $token = $this->tokenFor($owner, "project:{$project->slug}:sprints:write");

        // Developer may progress an existing sprint.
        $this->asAgent($token)
            ->patchJson("/api/agent/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'name' => 'Progressed by dev agent',
            ])
            ->assertStatus(200);

        // But may not shape a new one (product-owner only).
        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/sprints", [
                'slug' => 'dev-sprint', 'name' => 'Dev sprint',
            ])
            ->assertStatus(403);
    }

    // --- a non-product-owner agent sees only its owner's submissions ----------

    public function test_non_owner_role_sees_only_its_own_submissions(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project, 'developer');
        // One the owner filed, two by other humans.
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $owner->id]);
        Submission::factory()->count(2)->create(['project_id' => $project->id]);
        $token = $this->tokenFor($owner, "project:{$project->slug}:submissions:read");

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    // --- wildcard no longer bypasses the owner's role -------------------------

    public function test_wildcard_token_is_still_bound_by_owner_role(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id]);
        // Wildcard clears the ability gate, but the owner has no project role.
        $owner = $this->owner($project, null);
        $token = $this->tokenFor($owner, '*');

        $this->asAgent($token)
            ->getJson("/api/agent/projects/{$project->slug}/stories")
            ->assertStatus(404);
    }

    // --- role changes propagate with no reissue ------------------------------

    public function test_role_revocation_neuters_a_live_token(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project, 'product-owner');
        $token = $this->tokenFor($owner, "project:{$project->slug}:stories:write");

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'first', 'title' => 'First',
            ])
            ->assertStatus(201);

        // Owner loses the project entirely — the same token now sees nothing.
        $project->users()->detach($owner->id);

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'second', 'title' => 'Second',
            ])
            ->assertStatus(404);
    }

    public function test_role_downgrade_narrows_a_live_token(): void
    {
        $project = Project::factory()->create();
        $owner = $this->owner($project, 'product-owner');
        $token = $this->tokenFor($owner, "project:{$project->slug}:stories:write");

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'authored', 'title' => 'Authored',
            ])
            ->assertStatus(201);

        // Demoted to stakeholder — still a member (visible, so 403 not 404) but
        // no longer able to author the backlog.
        $project->users()->updateExistingPivot($owner->id, ['role' => 'stakeholder']);

        $this->asAgent($token)
            ->postJson("/api/agent/projects/{$project->slug}/stories", [
                'slug' => 'after-demotion', 'title' => 'After demotion',
            ])
            ->assertStatus(403);
    }
}
