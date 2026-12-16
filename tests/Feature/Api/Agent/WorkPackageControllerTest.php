<?php

namespace Tests\Feature\Api\Agent;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The agent work package surface: an agent (a token acting as its human) finds and works
 * the work packages assigned to that human. Every write runs through the same rules as
 * the human surface (WorkPackagePolicy + ManagesWorkPackages), judged by the
 * owner's LIVE role.
 */
class WorkPackageControllerTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function tokenFor(User $user, Project $project): string
    {
        return AgentToken::mint($user, 'agent', [$project])->plainTextToken;
    }

    private function asAgent(string $token): self
    {
        // Each call is a new HTTP request: resolve the token's user afresh.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function base(Project $project, ?Sprint $sprint = null): string
    {
        return "/api/agent/v1/projects/{$project->slug}".($sprint ? "/sprints/{$sprint->slug}" : '');
    }

    // Running, so its work can be taken (RunningSprintTest covers the others).
    private function sprint(Project $project): Sprint
    {
        return Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
    }

    private function workPackage(Sprint $sprint, array $attributes = []): WorkPackage
    {
        return WorkPackage::factory()->create(['sprint_id' => $sprint->id] + $attributes);
    }

    // --- project-wide list --------------------------------------------------------

    public function test_project_list_spans_sprints_with_sprint_slug_in_sprint_then_position_order(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $alpha = Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'a-sprint']);
        $beta = Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'b-sprint']);
        $b1 = $this->workPackage($beta, ['position' => 1]);
        $a2 = $this->workPackage($alpha, ['position' => 2]);
        $a1 = $this->workPackage($alpha, ['position' => 1]);
        $this->workPackage(Sprint::factory()->create(), ['position' => 1]); // another project

        $response = $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($project).'/work-packages')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissingPath('data.0.can');

        $this->assertSame([$a1->id, $a2->id, $b1->id], $response->json('data.*.id'));
        $this->assertSame('a-sprint', $response->json('data.0.sprint'));
    }

    public function test_assignee_me_returns_only_the_humans_work_packages(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $other = $this->member('developer', $project);
        $mine = $this->workPackage($sprint, ['position' => 1, 'assignee_id' => $dev->id]);
        $this->workPackage($sprint, ['position' => 2, 'assignee_id' => $other->id]);
        $this->workPackage($sprint, ['position' => 3]);

        $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($project).'/work-packages?assignee=me')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.assignee.id', $dev->id);
    }

    public function test_status_filter_accepts_a_comma_list(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $open = $this->workPackage($sprint, ['position' => 1, 'assignee_id' => $dev->id]);
        $working = $this->workPackage($sprint, ['position' => 2, 'assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $this->workPackage($sprint, ['position' => 3, 'assignee_id' => $dev->id, 'status' => WorkPackageStatus::DONE]);

        $ids = $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($project).'/work-packages?assignee=me&status=open,in_progress')
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$open->id, $working->id], $ids);
    }

    public function test_unknown_status_filter_is_422(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);

        $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($project).'/work-packages?status=open,blocked')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_in_progress_is_visible_to_a_sibling_agent_of_the_same_human(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $first = $this->tokenFor($dev, $project);
        $second = $this->tokenFor($dev, $project);

        $this->asAgent($first)
            ->patchJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}", ['status' => 'in_progress'])
            ->assertOk();

        $this->asAgent($second)
            ->getJson($this->base($project).'/work-packages?assignee=me&status=open')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->asAgent($second)
            ->getJson($this->base($project, $sprint).'/work-packages')
            ->assertJsonPath('data.0.status', 'in_progress');
    }

    public function test_project_list_is_constant_query(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $token = $this->tokenFor($dev, $project);

        $count = function () use ($token, $project): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asAgent($token)->getJson($this->base($project).'/work-packages')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);
        // Sanctum stamps `last_used_at` whenever the clock has moved on since
        // the last use: a frozen clock and a warm-up call keep that out of the
        // measurements.
        $this->freezeTime();
        $count();
        $withOne = $count();
        foreach (range(1, 3) as $i) {
            $this->workPackage($this->sprint($project), ['assignee_id' => $this->member('developer', $project)->id]);
        }

        $this->assertSame($withOne, $count());
    }

    // --- the working loop: claim, start, hand over, finish ------------------------

    public function test_developer_agent_claims_starts_and_finishes(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint);
        $token = $this->tokenFor($dev, $project);
        $url = $this->base($project, $sprint)."/work-packages/{$workPackage->id}";

        $this->asAgent($token)->putJson("{$url}/assignee", ['user_id' => $dev->id])
            ->assertOk()->assertJsonPath('data.assignee.id', $dev->id);
        $this->asAgent($token)->patchJson($url, ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->asAgent($token)->patchJson($url, ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.status', 'done');
    }

    public function test_developer_agent_hands_over_and_it_resets_to_open(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $colleague = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id, 'status' => WorkPackageStatus::IN_PROGRESS]);

        $this->asAgent($this->tokenFor($dev, $project))
            ->putJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}/assignee", ['user_id' => $colleague->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $colleague->id)
            ->assertJsonPath('data.status', 'open');
    }

    public function test_developer_agent_cannot_take_someone_elses_work_package_or_delete(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $this->member('developer', $project)->id]);
        $token = $this->tokenFor($dev, $project);
        $url = $this->base($project, $sprint)."/work-packages/{$workPackage->id}";

        $this->asAgent($token)->putJson("{$url}/assignee", ['user_id' => $dev->id])->assertForbidden();
        $this->asAgent($token)->patchJson($url, ['status' => 'done'])->assertForbidden();
        $this->asAgent($token)->deleteJson($url)->assertForbidden();
    }

    public function test_product_owner_agent_creates_assigns_anyone_and_deletes(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $token = $this->tokenFor($owner, $project);

        $id = $this->asAgent($token)->postJson($this->base($project, $sprint).'/work-packages', ['title' => 'Split me'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->json('data.id');
        $url = $this->base($project, $sprint)."/work-packages/{$id}";

        $this->asAgent($token)->patchJson($url, ['title' => 'Split me well'])->assertOk()->assertJsonPath('data.title', 'Split me well');
        $this->asAgent($token)->putJson("{$url}/assignee", ['user_id' => $dev->id])->assertOk();
        $this->asAgent($token)->deleteJson($url)->assertNoContent();

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_stakeholder_agent_neither_reads_nor_writes(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $stakeholder = $this->member('stakeholder', $project);
        $workPackage = $this->workPackage($sprint);
        $token = $this->tokenFor($stakeholder, $project);

        $this->asAgent($token)->getJson($this->base($project, $sprint).'/work-packages')->assertForbidden();
        $this->asAgent($token)->postJson($this->base($project, $sprint).'/work-packages', ['title' => 'x'])->assertForbidden();
        $this->asAgent($token)->putJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}/assignee", ['user_id' => $stakeholder->id])->assertForbidden();
    }

    // --- scope and surface separation ---------------------------------------------

    public function test_token_scoped_to_another_project_is_403(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $other->id]);
        $dev = $this->member('developer', $project);
        $other->users()->attach($dev->id, ['role' => 'developer']);

        // The project.scope middleware refuses a project outside the token's scope.
        $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($other).'/work-packages')
            ->assertForbidden();
        $this->asAgent($this->tokenFor($dev, $project))
            ->getJson($this->base($other, $sprint).'/work-packages')
            ->assertForbidden();
    }

    public function test_work_package_from_another_sprint_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $foreign = $this->workPackage($this->sprint($project));

        $this->asAgent($this->tokenFor($owner, $project))
            ->patchJson($this->base($project, $sprint)."/work-packages/{$foreign->id}", ['title' => 'x'])
            ->assertNotFound();
    }

    public function test_show_returns_the_whole_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $developer = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['description' => 'The long body.', 'checklist' => [['text' => 'Red', 'done' => true]]]);
        $workPackage->comments()->create(['user_id' => $developer->id, 'body' => 'A note']);

        $this->asAgent($this->tokenFor($developer, $project))
            ->getJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $workPackage->id)
            ->assertJsonPath('data.sprint', $sprint->slug)
            ->assertJsonPath('data.description', 'The long body.')
            ->assertJsonPath('data.checklist', [['text' => 'Red', 'done' => true]])
            ->assertJsonPath('data.comment_count', 1)
            ->assertJsonMissingPath('data.can');
    }

    public function test_show_of_a_work_package_from_another_sprint_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $foreign = $this->workPackage($this->sprint($project));

        $this->asAgent($this->tokenFor($owner, $project))
            ->getJson($this->base($project, $sprint)."/work-packages/{$foreign->id}")
            ->assertNotFound();
    }

    public function test_stakeholder_agent_cannot_show_a_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $stakeholder = $this->member('stakeholder', $project);
        $workPackage = $this->workPackage($sprint);

        $this->asAgent($this->tokenFor($stakeholder, $project))
            ->getJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}")
            ->assertForbidden();
    }

    public function test_session_cannot_use_the_agent_work_package_routes(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)
            ->getJson($this->base($project).'/work-packages')
            ->assertForbidden();
    }

    // --- live role ----------------------------------------------------------------

    public function test_removal_from_the_project_neuters_a_live_token(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $token = $this->tokenFor($dev, $project);

        $this->asAgent($token)->getJson($this->base($project).'/work-packages?assignee=me')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.members.destroy', ['project' => $project->slug, 'user' => $dev->id]))
            ->assertNoContent();

        $this->asAgent($token)->getJson($this->base($project).'/work-packages?assignee=me')->assertNotFound();
        $this->asAgent($token)->patchJson($this->base($project, $sprint)."/work-packages/{$workPackage->id}", ['status' => 'done'])->assertNotFound();
    }

    public function test_downgrade_to_stakeholder_blocks_writes_on_a_live_token(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);
        $workPackage = $this->workPackage($sprint, ['assignee_id' => $dev->id]);
        $token = $this->tokenFor($dev, $project);
        $url = $this->base($project, $sprint)."/work-packages/{$workPackage->id}";

        $this->asAgent($token)->patchJson($url, ['status' => 'in_progress'])->assertOk();

        $project->users()->updateExistingPivot($dev->id, ['role' => 'stakeholder']);

        $this->asAgent($token)->patchJson($url, ['status' => 'done'])->assertForbidden();
        $this->asAgent($token)->getJson($this->base($project).'/work-packages')->assertForbidden();
    }
}
