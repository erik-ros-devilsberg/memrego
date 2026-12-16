<?php

namespace Tests\Feature\Api;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use App\Support\AgentToken;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The human list endpoints must cost the same number of queries for 1 row as for
 * many: the viewer's role is looked up once per request, not once per row, and
 * rows never lazy-load their project. Each endpoint gets a growth test (1 row vs
 * 4 rows) and a lazy-loading-prevented test.
 */
class IndexQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * Queries run by one GET as the given user.
     */
    private function queriesFor(User $user, string $url): int
    {
        // A fresh model per request, as in production: an already-loaded
        // `projects` relation from an earlier request would hide queries.
        $fresh = $user->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($fresh)->getJson($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /**
     * Assert the endpoint's query count is identical with 1 row and with 4.
     * `$addRow` creates one more row each time it is called.
     */
    private function assertConstantQueries(User $user, string $url, Closure $addRow): void
    {
        $addRow();
        $withOne = $this->queriesFor($user, $url);

        foreach (range(1, 3) as $i) {
            $addRow();
        }
        $withFour = $this->queriesFor($user, $url);

        $this->assertSame($withOne, $withFour, "Query count grew with rows on {$url}");
    }

    /**
     * Run the GET with lazy loading forbidden, so any per-row relation fetch throws.
     */
    private function assertNoLazyLoading(User $user, string $url, int $expectedRows): void
    {
        Model::preventLazyLoading();

        try {
            $this->actingAs($user->fresh())->getJson($url)->assertOk()->assertJsonCount($expectedRows, 'data');
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    // --- Projects ---------------------------------------------------------------

    public function test_projects_index_is_constant_for_a_member(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->assertConstantQueries($user, route('api.projects.index'), function () use ($user) {
            Project::factory()->create()->users()->attach($user->id, ['role' => 'stakeholder']);
        });
    }

    public function test_projects_index_is_constant_for_an_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertConstantQueries($admin, route('api.projects.index'), fn () => Project::factory()->create());
    }

    public function test_projects_index_does_not_lazy_load(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        foreach (range(1, 3) as $i) {
            Project::factory()->create()->users()->attach($user->id, ['role' => 'product-owner']);
        }

        $this->assertNoLazyLoading($user, route('api.projects.index'), 3);
    }

    // --- Stories ----------------------------------------------------------------

    public function test_stories_index_is_constant(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member('product-owner', $project);

        $this->assertConstantQueries(
            $viewer,
            route('projects.stories.index', ['project' => $project->slug]),
            fn () => UserStory::factory()->create(['project_id' => $project->id]),
        );
    }

    public function test_stories_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member('stakeholder', $project);
        UserStory::factory()->count(3)->create(['project_id' => $project->id]);

        $this->assertNoLazyLoading($viewer, route('projects.stories.index', ['project' => $project->slug]), 3);
    }

    // --- Roadmaps ---------------------------------------------------------------

    public function test_roadmaps_index_is_constant(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member('developer', $project);

        $this->assertConstantQueries(
            $viewer,
            route('api.projects.roadmaps.index', ['project' => $project->slug]),
            fn () => Milestone::factory()->count(2)->for(Roadmap::factory()->for($project)->create(['created_by' => $viewer->id]))->create(),
        );
    }

    public function test_roadmaps_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member('stakeholder', $project);
        foreach (range(1, 3) as $i) {
            Milestone::factory()->for(Roadmap::factory()->for($project)->create(['created_by' => $viewer->id]))->create();
        }

        $this->assertNoLazyLoading($viewer, route('api.projects.roadmaps.index', ['project' => $project->slug]), 3);
    }

    // --- Sprints ----------------------------------------------------------------

    public function test_sprints_index_is_constant(): void
    {
        $project = Project::factory()->create();
        $viewer = $this->member('developer', $project);

        $this->assertConstantQueries(
            $viewer,
            "/api/projects/{$project->slug}/sprints",
            fn () => Sprint::factory()->create(['project_id' => $project->id]),
        );
    }

    // --- Sprint work packages -----------------------------------------------------------

    public function test_work_packages_index_is_constant(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $viewer = $this->member('developer', $project);

        // Each work package has a different assignee, so a per-row assignee lookup shows.
        $this->assertConstantQueries(
            $viewer,
            route('api.projects.sprints.work-packages.index', ['project' => $project->slug, 'sprint' => $sprint->slug]),
            fn () => WorkPackage::factory()->create([
                'sprint_id' => $sprint->id,
                'assignee_id' => $this->member('developer', $project)->id,
            ]),
        );
    }

    public function test_work_packages_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id]);
        $viewer = $this->member('developer', $project);
        foreach (range(1, 3) as $i) {
            WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $this->member('developer', $project)->id]);
        }

        $this->assertNoLazyLoading($viewer, route('api.projects.sprints.work-packages.index', ['project' => $project->slug, 'sprint' => $sprint->slug]), 3);
    }

    // --- Submissions ------------------------------------------------------------

    public function test_submissions_index_is_constant_for_the_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $submitter = $this->member('stakeholder', $project);

        $this->assertConstantQueries(
            $owner,
            "/api/projects/{$project->slug}/submissions",
            fn () => Submission::factory()->create(['project_id' => $project->id, 'user_id' => $submitter->id]),
        );
    }

    public function test_submissions_index_is_constant_for_a_submitter(): void
    {
        $project = Project::factory()->create();
        $submitter = $this->member('stakeholder', $project);

        $this->assertConstantQueries(
            $submitter,
            "/api/projects/{$project->slug}/submissions",
            fn () => Submission::factory()->create(['project_id' => $project->id, 'user_id' => $submitter->id]),
        );
    }

    public function test_submissions_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->count(3)->create(['project_id' => $project->id, 'user_id' => $owner->id]);

        $this->assertNoLazyLoading($owner, "/api/projects/{$project->slug}/submissions", 3);
    }

    // --- Members ----------------------------------------------------------------

    public function test_members_index_is_constant_for_the_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        // Every row asks "may the owner manage this member?", which checks the
        // member's own role.
        $this->assertConstantQueries(
            $owner,
            route('api.projects.members.index', ['project' => $project->slug]),
            fn () => $this->member('developer', $project),
        );
    }

    public function test_members_index_is_constant_for_an_admin(): void
    {
        $project = Project::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->assertConstantQueries(
            $admin,
            route('api.projects.members.index', ['project' => $project->slug]),
            fn () => $this->member('stakeholder', $project),
        );
    }

    public function test_members_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $this->member('developer', $project);
        $this->member('stakeholder', $project);

        $this->assertNoLazyLoading($owner, route('api.projects.members.index', ['project' => $project->slug]), 3);
    }

    // --- Agent tokens -----------------------------------------------------------

    public function test_tokens_index_is_constant_for_the_product_owner(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        // Each token has a different owner, so a per-row owner lookup would show.
        $this->assertConstantQueries(
            $owner,
            route('api.projects.tokens.index', ['project' => $project->slug]),
            fn () => AgentToken::mint($this->member('developer', $project), 'agent', [$project]),
        );
    }

    public function test_tokens_index_does_not_lazy_load(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        foreach (range(1, 3) as $i) {
            AgentToken::mint($this->member('developer', $project), "agent {$i}", [$project]);
        }

        $this->assertNoLazyLoading($owner, route('api.projects.tokens.index', ['project' => $project->slug]), 3);
    }

    // --- Story comments ---------------------------------------------------------

    public function test_users_index_is_constant_for_an_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $project = Project::factory()->create();

        $this->assertConstantQueries($admin, route('api.users.index'), fn () => $this->member('developer', $project));
    }

    public function test_users_index_does_not_lazy_load(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->member('developer', Project::factory()->create());

        $this->assertNoLazyLoading($admin, route('api.users.index'), 2);
    }

    public function test_request_comments_index_is_constant_for_a_moderator(): void
    {
        $project = Project::factory()->create();
        $submission = Submission::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);
        $author = $this->member('stakeholder', $project);

        $this->assertConstantQueries(
            $owner,
            route('api.projects.submissions.comments.index', [$project, $submission]),
            fn () => $submission->comments()->create(['user_id' => $author->id, 'body' => 'A thought']),
        );
    }

    public function test_comments_index_is_constant_for_a_moderator(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $owner = $this->member('product-owner', $project);
        $author = $this->member('stakeholder', $project);

        // Someone else's comments: every row asks "may the owner delete this?".
        $this->assertConstantQueries(
            $owner,
            route('api.projects.stories.comments.index', ['project' => $project->slug, 'story' => $story->slug]),
            fn () => $story->comments()->create(['user_id' => $author->id, 'body' => 'A thought']),
        );
    }
}
