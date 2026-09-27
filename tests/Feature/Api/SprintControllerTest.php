<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'two_factor_confirmed_at' => now(),
        ]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/sprints")->assertStatus(401);
    }

    public function test_member_sees_only_their_projects_sprints(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->count(2)->create(['project_id' => $project->id]);
        $other = Project::factory()->create();
        Sprint::factory()->create(['project_id' => $other->id]);

        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->actingAs($user)->getJson("/api/projects/{$other->slug}/sprints")->assertStatus(404);
    }

    public function test_index_includes_shaper_name_and_story_count(): void
    {
        $project = Project::factory()->create();
        $shaper = User::factory()->create(['name' => 'Ada Agent']);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'shaped_by' => $shaper->id]);
        $sprint->stories()->attach(UserStory::factory()->count(2)->create(['project_id' => $project->id]));

        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertStatus(200)
            ->assertJsonPath('data.0.shaped_by_name', 'Ada Agent')
            ->assertJsonPath('data.0.stories_count', 2);
    }

    public function test_team_member_can_create_and_shaped_by_is_stamped(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $user = $this->member('product-owner', $project);

        $response = $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'sprint-one', 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
            'name' => 'Sprint One',
            'goal' => 'Ship it.',
            'acceptance_criteria' => [['text' => 'works', 'done' => false]],
            'stories' => [$story->slug],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.slug', 'sprint-one')
            ->assertJsonPath('data.status', SprintStatus::PROPOSED)
            ->assertJsonPath('data.shaped_by', $user->id);

        $this->assertDatabaseHas('sprint_story', ['user_story_id' => $story->id]);
    }

    public function test_create_requires_a_start_and_end_date(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'undated', 'name' => 'Undated',
        ])->assertStatus(422)->assertJsonValidationErrors(['start_date', 'end_date']);
    }

    public function test_dates_are_stored_and_returned_as_plain_dates(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'week-40', 'name' => 'Week 40',
            'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
        ])->assertStatus(201)
            ->assertJsonPath('data.start_date', '2026-09-28')
            ->assertJsonPath('data.end_date', '2026-10-02');

        $this->actingAs($user)->getJson("/api/projects/{$project->slug}/sprints")
            ->assertJsonPath('data.0.start_date', '2026-09-28')
            ->assertJsonPath('data.0.end_date', '2026-10-02');
    }

    public function test_a_one_day_sprint_is_allowed_but_the_end_cannot_precede_the_start(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);
        $url = "/api/projects/{$project->slug}/sprints";

        $this->actingAs($user)->postJson($url, [
            'slug' => 'backwards', 'name' => 'Backwards',
            'start_date' => '2026-10-02', 'end_date' => '2026-09-28',
        ])->assertStatus(422)->assertJsonValidationErrors('end_date');

        $this->actingAs($user)->postJson($url, [
            'slug' => 'one-day', 'name' => 'One day',
            'start_date' => '2026-10-02', 'end_date' => '2026-10-02',
        ])->assertStatus(201);
    }

    public function test_updating_one_date_is_checked_against_the_stored_other(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id, 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
        ]);
        $user = $this->member('product-owner', $project);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}";

        $this->actingAs($user)->patchJson($url, ['end_date' => '2026-09-27'])
            ->assertStatus(422)->assertJsonValidationErrors('end_date');
        $this->actingAs($user)->patchJson($url, ['start_date' => '2026-10-03'])
            ->assertStatus(422)->assertJsonValidationErrors('end_date');

        $this->actingAs($user)->patchJson($url, ['end_date' => '2026-10-09'])
            ->assertOk()->assertJsonPath('data.end_date', '2026-10-09');
    }

    public function test_an_undated_sprint_can_still_be_updated_without_dates(): void
    {
        // Sprints from before dates existed keep null dates until someone sets them.
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id, 'start_date' => null, 'end_date' => null,
        ]);
        $user = $this->member('product-owner', $project);

        $this->actingAs($user)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
            'name' => 'Renamed',
        ])->assertOk()->assertJsonPath('data.start_date', null);

        $this->actingAs($user)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
            'start_date' => null,
        ])->assertStatus(422)->assertJsonValidationErrors('start_date');
    }

    public function test_legacy_tasks_json_is_ignored_on_create_and_update(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('product-owner', $project);

        // Work packages are their own resource; the old tasks checklist field is dropped.
        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'sprint-one', 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
            'name' => 'Sprint One',
            'tasks' => [['text' => 'build', 'done' => false]],
        ])->assertStatus(201)->assertJsonMissingPath('data.tasks');

        $this->actingAs($user)->patchJson("/api/projects/{$project->slug}/sprints/sprint-one", [
            'tasks' => [['text' => 'build', 'done' => true]],
        ])->assertOk()->assertJsonMissingPath('data.tasks');

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_client_cannot_create(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'nope', 'name' => 'Nope', 'start_date' => '2026-09-28', 'end_date' => '2026-10-02',
        ])->assertStatus(403);
    }

    public function test_slug_is_unique_per_project(): void
    {
        $project = Project::factory()->create();
        Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'dup']);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 'dup', 'name' => 'Dup',
        ])->assertStatus(422)->assertJsonValidationErrors('slug');
    }

    public function test_status_must_be_one_of_the_allowed_values(): void
    {
        $project = Project::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
            'slug' => 's', 'name' => 'S', 'status' => 'banana',
        ])->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_status_can_move_freely_between_allowed_values(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::DONE]);
        $admin = $this->admin();

        // done -> proposed is fine; no transition rules.
        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
            'status' => SprintStatus::PROPOSED,
        ])->assertStatus(200)->assertJsonPath('data.status', SprintStatus::PROPOSED);
    }

    public function test_a_developer_moves_a_sprint_to_review_and_back_without_touching_its_stories(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $developer = $this->member('developer', $project);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}";

        $this->actingAs($developer)->patchJson($url, ['status' => SprintStatus::REVIEW])
            ->assertStatus(200)->assertJsonPath('data.status', SprintStatus::REVIEW);
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);

        // Sent back for more work.
        $this->actingAs($developer)->patchJson($url, ['status' => SprintStatus::IN_PROGRESS])
            ->assertStatus(200)->assertJsonPath('data.status', SprintStatus::IN_PROGRESS);
    }

    public function test_a_plain_write_cannot_set_approved_or_done(): void
    {
        // Both have their own human-only endpoint that records who and when;
        // a plain write would skip that record.
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $sprint->stories()->attach($story->id);
        $admin = $this->admin();

        foreach ([SprintStatus::APPROVED, SprintStatus::DONE] as $status) {
            $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", [
                'status' => $status,
            ])->assertStatus(422)->assertJsonValidationErrors('status');

            $this->actingAs($admin)->postJson("/api/projects/{$project->slug}/sprints", [
                'slug' => "new-{$status}", 'name' => 'N', 'status' => $status,
            ])->assertStatus(422)->assertJsonValidationErrors('status');
        }

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id, 'status' => SprintStatus::REVIEW]);
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);
    }

    public function test_token_request_cannot_approve_but_the_same_human_can_via_session(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::PROPOSED]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        $sprint->stories()->attach($story->id);

        // Same product-owner human, two ways in. Via a personal access token
        // (an agent) approval is refused...
        $human = $this->member('product-owner', $project);
        $token = $human->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(403);

        // ...but the same human at the dashboard (session) can approve.
        $this->actingAs($human)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::APPROVED)
            ->assertJsonPath('data.approved_by', $human->id);

        // Cascade: the linked story moved to in_sprint.
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::IN_SPRINT]);
    }

    public function test_cancel_reverts_stories_to_backlog(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::APPROVED]);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $sprint->stories()->attach($story->id);
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', SprintStatus::CANCELLED);

        // Even a done story reverts — cascade is a direct set, no reopen flag needed.
        $this->assertDatabaseHas('user_stories', ['id' => $story->id, 'status' => UserStoryStatus::BACKLOG]);
    }

    private function sprintWithStories(Project $project, string $status, array $storyStatuses): array
    {
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => $status, 'acceptance_criteria' => []]);
        $stories = [];
        foreach ($storyStatuses as $slug => $storyStatus) {
            $stories[$slug] = UserStory::factory()->create([
                'project_id' => $project->id, 'slug' => $slug, 'status' => $storyStatus,
            ]);
            $sprint->stories()->attach($stories[$slug]->id);
        }

        return [$sprint, $stories];
    }

    public function test_closing_keeps_done_stories_and_sends_the_rest_where_the_owner_says(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-done' => UserStoryStatus::DONE,
            '02-back' => UserStoryStatus::IN_SPRINT,
            '03-onward' => UserStoryStatus::IN_SPRINT,
        ]);
        $next = Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'next', 'status' => SprintStatus::APPROVED]);
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
            'unfinished' => ['02-back' => 'backlog', '03-onward' => 'next'],
        ])->assertOk()
            ->assertJsonPath('data.status', SprintStatus::DONE)
            ->assertJsonPath('data.closed_by', $owner->id);

        $this->assertNotNull($sprint->fresh()->closed_at);
        $this->assertSame(UserStoryStatus::DONE, $stories['01-done']->fresh()->status);
        $this->assertSame(UserStoryStatus::BACKLOG, $stories['02-back']->fresh()->status);
        $this->assertSame(UserStoryStatus::IN_SPRINT, $stories['03-onward']->fresh()->status);
        $this->assertTrue($next->stories()->whereKey($stories['03-onward']->id)->exists());
        // The closed sprint keeps its links as history.
        $this->assertSame(3, $sprint->stories()->count());
    }

    public function test_a_story_moved_into_a_proposed_sprint_is_shaping(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::IN_PROGRESS, [
            '01-onward' => UserStoryStatus::IN_SPRINT,
        ]);
        Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'planned', 'status' => SprintStatus::PROPOSED]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'unfinished' => ['01-onward' => 'planned'],
            ])->assertOk();

        $this->assertSame(UserStoryStatus::SHAPING, $stories['01-onward']->fresh()->status);
    }

    public function test_close_is_refused_while_an_unfinished_story_has_no_choice(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-left' => UserStoryStatus::IN_SPRINT,
            '02-back' => UserStoryStatus::IN_SPRINT,
        ]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'unfinished' => ['02-back' => 'backlog'],
            ])->assertStatus(422)->assertJsonValidationErrors('unfinished.01-left');

        $this->assertSame(SprintStatus::REVIEW, $sprint->fresh()->status);
        $this->assertSame(UserStoryStatus::IN_SPRINT, $stories['02-back']->fresh()->status);
    }

    public function test_a_story_only_moves_into_another_open_sprint_of_the_project(): void
    {
        $project = Project::factory()->create();
        [$sprint] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-left' => UserStoryStatus::IN_SPRINT,
        ]);
        Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'finished', 'status' => SprintStatus::DONE]);
        Sprint::factory()->create(['project_id' => Project::factory()->create()->id, 'slug' => 'elsewhere', 'status' => SprintStatus::APPROVED]);
        $owner = $this->member('product-owner', $project);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}/close";

        foreach (['finished', 'elsewhere', $sprint->slug, 'nowhere'] as $target) {
            $this->actingAs($owner)->patchJson($url, ['unfinished' => ['01-left' => $target]])
                ->assertStatus(422)->assertJsonValidationErrors('unfinished.01-left');
        }
        $this->assertSame(SprintStatus::REVIEW, $sprint->fresh()->status);
    }

    public function test_only_a_started_sprint_can_be_closed(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        foreach ([SprintStatus::PROPOSED, SprintStatus::DONE, SprintStatus::CANCELLED] as $status) {
            $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => $status]);
            $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close")
                ->assertStatus(422)->assertJsonValidationErrors('status');
        }

        foreach ([SprintStatus::APPROVED, SprintStatus::IN_PROGRESS, SprintStatus::REVIEW] as $status) {
            $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => $status, 'acceptance_criteria' => []]);
            $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close")
                ->assertOk();
        }
    }

    public function test_only_a_human_product_owner_can_close(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}/close";

        foreach (['developer', 'stakeholder'] as $role) {
            $this->actingAs($this->member($role, $project))->patchJson($url)->assertStatus(403);
        }

        // A token is an agent, even when it belongs to a product owner or an admin.
        foreach ([$this->member('product-owner', $project), $this->admin()] as $human) {
            $token = $human->createToken('agent', ["project:{$project->slug}"])->plainTextToken;
            $this->withHeader('Authorization', "Bearer {$token}")->patchJson($url)->assertStatus(403);
            $this->app['auth']->forgetGuards();
        }

        $this->assertDatabaseHas('sprints', [
            'id' => $sprint->id,
            'status' => SprintStatus::REVIEW,
            'closed_by' => null,
        ]);
    }

    public function test_close_can_accept_an_unfinished_story(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-finished' => UserStoryStatus::IN_SPRINT,
        ]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'unfinished' => ['01-finished' => 'accept'],
            ])->assertOk();

        $this->assertSame(UserStoryStatus::DONE, $stories['01-finished']->fresh()->status);
    }

    public function test_close_requires_a_choice_for_every_open_criterion(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW, 'acceptance_criteria' => [
            ['text' => 'Met already', 'done' => true],
            ['text' => 'Still open', 'done' => false],
        ]]);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}/close";
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson($url)
            ->assertStatus(422)->assertJsonValidationErrors('criteria.1');
        $this->actingAs($owner)->patchJson($url, ['criteria' => [1 => 'nowhere']])
            ->assertStatus(422)->assertJsonValidationErrors('criteria.1');

        $this->assertSame(SprintStatus::REVIEW, $sprint->fresh()->status);
    }

    public function test_close_marks_criteria_met_waived_or_carried_to_another_sprint(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW, 'acceptance_criteria' => [
            ['text' => 'Met now', 'done' => false],
            ['text' => 'Not needed', 'done' => false],
            ['text' => 'Next time', 'done' => false],
        ]]);
        $next = Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'next', 'status' => SprintStatus::PROPOSED, 'acceptance_criteria' => [
            ['text' => 'Its own', 'done' => false],
        ]]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'criteria' => [0 => 'met', 1 => 'waived', 2 => 'next'],
            ])->assertOk();

        $this->assertSame([
            ['text' => 'Met now', 'done' => true],
            ['text' => 'Not needed', 'done' => false, 'waived' => true],
            ['text' => 'Next time', 'done' => false, 'carried_to' => 'next'],
        ], $sprint->fresh()->acceptance_criteria);
        $this->assertSame([
            ['text' => 'Its own', 'done' => false],
            ['text' => 'Next time', 'done' => false],
        ], $next->fresh()->acceptance_criteria);
    }

    public function test_close_requires_a_choice_for_every_open_work_package(): void
    {
        $project = Project::factory()->create();
        [$sprint] = $this->sprintWithStories($project, SprintStatus::REVIEW, []);
        WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'status' => WorkPackageStatus::DONE]);
        $open = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'status' => WorkPackageStatus::OPEN]);
        $url = "/api/projects/{$project->slug}/sprints/{$sprint->slug}/close";
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->patchJson($url)
            ->assertStatus(422)->assertJsonValidationErrors("work_packages.{$open->id}");
        $this->actingAs($owner)->patchJson($url, ['work_packages' => [$open->id => 'nowhere']])
            ->assertStatus(422)->assertJsonValidationErrors("work_packages.{$open->id}");

        $this->assertSame(SprintStatus::REVIEW, $sprint->fresh()->status);
    }

    public function test_close_finishes_drops_or_moves_open_work_packages(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-onward' => UserStoryStatus::IN_SPRINT,
            '02-back' => UserStoryStatus::IN_SPRINT,
        ]);
        $next = Sprint::factory()->create(['project_id' => $project->id, 'slug' => 'next', 'status' => SprintStatus::APPROVED]);
        WorkPackage::factory()->create(['sprint_id' => $next->id, 'position' => 4]);
        $finish = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'status' => WorkPackageStatus::IN_PROGRESS]);
        $drop = WorkPackage::factory()->create(['sprint_id' => $sprint->id]);
        $withStory = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 1, 'user_story_id' => $stories['01-onward']->id]);
        $storyLeft = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'position' => 2, 'user_story_id' => $stories['02-back']->id]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'unfinished' => ['01-onward' => 'next', '02-back' => 'backlog'],
                'work_packages' => [
                    $finish->id => 'done',
                    $drop->id => 'drop',
                    $withStory->id => 'next',
                    $storyLeft->id => 'next',
                ],
            ])->assertOk();

        $this->assertSame(WorkPackageStatus::DONE, $finish->fresh()->status);
        $this->assertModelMissing($drop);
        $this->assertSame($next->id, $withStory->fresh()->sprint_id);
        $this->assertSame(5, $withStory->fresh()->position);
        // The story moved along, so the link still points into the work package's sprint.
        $this->assertSame($stories['01-onward']->id, $withStory->fresh()->user_story_id);
        // The story went to the backlog, not to next: the link would point outside the sprint.
        $this->assertSame($next->id, $storyLeft->fresh()->sprint_id);
        $this->assertNull($storyLeft->fresh()->user_story_id);
    }

    public function test_nothing_changes_when_one_choice_is_invalid(): void
    {
        $project = Project::factory()->create();
        [$sprint, $stories] = $this->sprintWithStories($project, SprintStatus::REVIEW, [
            '01-back' => UserStoryStatus::IN_SPRINT,
        ]);
        $open = WorkPackage::factory()->create(['sprint_id' => $sprint->id]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/close", [
                'unfinished' => ['01-back' => 'backlog'],
                'work_packages' => [$open->id => 'elsewhere'],
            ])->assertStatus(422);

        $this->assertSame(UserStoryStatus::IN_SPRINT, $stories['01-back']->fresh()->status);
        $this->assertSame(WorkPackageStatus::OPEN, $open->fresh()->status);
    }

    public function test_editing_a_closed_sprint_keeps_its_close_record(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::DONE]);
        $criteria = [
            ['text' => 'Not needed', 'done' => false, 'waived' => true],
            ['text' => 'Next time', 'done' => false, 'carried_to' => 'next'],
        ];

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}", ['acceptance_criteria' => $criteria])
            ->assertOk();

        $this->assertSame($criteria, $sprint->fresh()->acceptance_criteria);
    }

    public function test_the_sign_off_route_is_gone(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::REVIEW]);

        $this->actingAs($this->member('product-owner', $project))
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/sign-off")
            ->assertNotFound();
    }

    public function test_an_admins_token_cannot_approve(): void
    {
        $project = Project::factory()->create();
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::PROPOSED]);
        $token = $this->admin()->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson("/api/projects/{$project->slug}/sprints/{$sprint->slug}/approve")
            ->assertStatus(403);

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id, 'status' => SprintStatus::PROPOSED]);
    }
}
