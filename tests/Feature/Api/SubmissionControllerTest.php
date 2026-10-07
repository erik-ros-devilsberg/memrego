<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\SubmissionType;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubmissionControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    public function test_index_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson("/api/projects/{$project->slug}/submissions")->assertStatus(401);
    }

    public function test_stakeholder_can_create_a_submission(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $response = $this->actingAs($user)->postJson("/api/projects/{$project->slug}/submissions", [
            'type' => SubmissionType::BUG,
            'title' => 'Login button is dead',
            'body' => 'Clicking it does nothing on mobile.',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.type', SubmissionType::BUG)
            ->assertJsonPath('data.status', SubmissionStatus::NEW)
            ->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('submissions', [
            'project_id' => $project->id,
            'user_id' => $user->id,
            'title' => 'Login button is dead',
            'status' => SubmissionStatus::NEW,
        ]);
    }

    public function test_create_requires_type_and_title(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        // The body (description) is optional, so it is never a required-field error.
        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/submissions", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type', 'title'])
            ->assertJsonMissingValidationErrors('body');
    }

    public function test_create_allows_a_missing_body(): void
    {
        // Sometimes the title says it all — a request needs no description.
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/submissions", [
            'type' => SubmissionType::FEATURE,
            'title' => 'Dark mode',
        ])->assertStatus(201);

        $this->assertDatabaseHas('submissions', [
            'project_id' => $project->id,
            'title' => 'Dark mode',
            'body' => null,
        ]);
    }

    public function test_create_rejects_an_unknown_type(): void
    {
        $project = Project::factory()->create();
        $user = $this->member('stakeholder', $project);

        $this->actingAs($user)->postJson("/api/projects/{$project->slug}/submissions", [
            'type' => 'question',
            'title' => 'Hi',
            'body' => 'There',
        ])->assertStatus(422)->assertJsonValidationErrors('type');
    }

    public function test_any_member_can_submit_including_the_product_owner(): void
    {
        // Deliberately permissive: any project member may file a request.
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $this->actingAs($owner)->postJson("/api/projects/{$project->slug}/submissions", [
            'type' => SubmissionType::FEATURE,
            'title' => 'Dark mode',
            'body' => 'Please.',
        ])->assertStatus(201);
    }

    public function test_non_member_cannot_see_or_create_submissions(): void
    {
        $project = Project::factory()->create();
        $outsider = User::factory()->create(['two_factor_confirmed_at' => now()]);

        // Don't leak existence — a project you're not on is 404 everywhere.
        $this->actingAs($outsider)->getJson("/api/projects/{$project->slug}/submissions")->assertStatus(404);
        $this->actingAs($outsider)->postJson("/api/projects/{$project->slug}/submissions", [
            'type' => SubmissionType::BUG, 'title' => 'x', 'body' => 'y',
        ])->assertStatus(404);
    }

    public function test_product_owner_sees_all_but_a_stakeholder_sees_only_their_own(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $alice = $this->member('stakeholder', $project);
        $bob = $this->member('stakeholder', $project);

        Submission::factory()->count(2)->create(['project_id' => $project->id, 'user_id' => $alice->id]);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $bob->id]);

        // Owner sees every submission on the project.
        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');

        // A stakeholder sees only the two they filed.
        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_index_filters_by_status_and_type(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->feature()->create(['project_id' => $project->id]);
        Submission::factory()->bug()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?type=bug")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', SubmissionType::BUG);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?status=new")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_stakeholder_cannot_view_another_users_submission(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $bob = $this->member('stakeholder', $project);
        $bobs = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $bob->id]);

        // Own is visible; another's is hidden (404, don't leak existence).
        $this->actingAs($bob)->getJson("/api/projects/{$project->slug}/submissions/{$bobs->id}")->assertStatus(200);
        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions/{$bobs->id}")->assertStatus(404);
    }

    public function test_submitter_can_edit_their_own_new_submission(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);

        $this->actingAs($alice)->patchJson("/api/projects/{$project->slug}/submissions/{$s->id}", [
            'title' => 'Clearer title',
        ])->assertStatus(200)->assertJsonPath('data.title', 'Clearer title');
    }

    public function test_product_owner_can_edit_any_new_submission(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $alice = $this->member('stakeholder', $project);
        $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/submissions/{$s->id}", [
            'body' => 'Reframed by the owner.',
        ])->assertStatus(200)->assertJsonPath('data.body', 'Reframed by the owner.');
    }

    public function test_a_stakeholder_cannot_edit_another_users_submission(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $bob = $this->member('stakeholder', $project);
        $bobs = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $bob->id]);

        $this->actingAs($alice)->patchJson("/api/projects/{$project->slug}/submissions/{$bobs->id}", [
            'title' => 'Hijack',
        ])->assertStatus(403);
    }

    public function test_a_triaged_submission_stays_editable_by_its_submitter(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $alice->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);

        $this->actingAs($alice)->patchJson("/api/projects/{$project->slug}/submissions/{$s->id}", [
            'title' => 'Still correctable',
        ])->assertStatus(200)->assertJsonPath('data.title', 'Still correctable');
    }

    public function test_index_exposes_edit_and_triage_abilities_in_a_can_block(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $owner = $this->member('product-owner', $project);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('meta.can_create', true)
            ->assertJsonPath('data.0.can.update', true)
            ->assertJsonPath('data.0.can.triage', false);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('data.0.can.triage', true);
    }

    public function test_index_and_show_expose_the_covering_story_block(): void
    {
        // The submitter sees what became of their request without a second call.
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $alice->id,
            'user_story_id' => $story->id,
        ]);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('data.0.user_story.slug', $story->slug)
            ->assertJsonPath('data.0.user_story.title', $story->title)
            ->assertJsonPath('data.0.user_story.status', $story->status);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions/{$s->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.user_story.slug', $story->slug);
    }

    public function test_the_covering_story_block_is_null_when_unlinked(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);

        // The key is always present so the SPA can render off it unconditionally.
        $response = $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200);

        $this->assertArrayHasKey('user_story', $response->json('data.0'));
        $this->assertNull($response->json('data.0.user_story'));
    }

    public function test_index_loads_covering_stories_in_one_query(): void
    {
        // Three submissions, three different stories — a lazy load would issue
        // one user_stories query per row.
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        foreach (range(1, 3) as $i) {
            $story = UserStory::factory()->create(['project_id' => $project->id]);
            Submission::factory()->create([
                'project_id' => $project->id,
                'user_story_id' => $story->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions")->assertStatus(200);

        $storyQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains($q['query'], 'user_stories'))
            ->count();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(1, $storyQueries);
    }

    public function test_index_and_show_name_who_filed_the_request_without_a_query_per_row(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $filer = User::factory()->create(['name' => 'Ada']);
        $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $filer->id]);
        Submission::factory()->count(2)->create(['project_id' => $project->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertOk()
            ->json('data');
        $userQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => preg_match('/from [`"]?users[`"]?/', $q['query']))
            ->count();
        DB::disableQueryLog();

        // One for the authenticated user, one for every filer at once.
        $this->assertLessThanOrEqual(2, $userQueries);
        $this->assertSame('Ada', collect($rows)->firstWhere('id', $s->id)['filed_by']['name']);

        $this->actingAs($owner)->getJson($this->url($project, $s))
            ->assertOk()
            ->assertJsonPath('data.filed_by', ['id' => $filer->id, 'name' => 'Ada'])
            ->assertJsonMissingPath('data.filed_by.email');
    }

    // --- triage: status follows the attached story -------------------------

    private function url(Project $project, Submission $s, string $action = ''): string
    {
        return "/api/projects/{$project->slug}/submissions/{$s->id}".($action === '' ? '' : "/{$action}");
    }

    public function test_attaching_a_story_promotes_the_request_from_new_or_declined(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        foreach ([SubmissionStatus::NEW, SubmissionStatus::DECLINED] as $status) {
            $s = Submission::factory()->create(['project_id' => $project->id, 'status' => $status]);

            $this->actingAs($owner)->putJson($this->url($project, $s, 'story'), ['user_story_id' => $story->id])
                ->assertStatus(200)
                ->assertJsonPath('data.status', SubmissionStatus::PROMOTED)
                ->assertJsonPath('data.user_story.slug', $story->slug)
                ->assertJsonPath('data.can.triage', true);
        }
    }

    public function test_attaching_again_replaces_the_story(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        [$first, $second] = UserStory::factory()->count(2)->create(['project_id' => $project->id]);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::PROMOTED,
            'user_story_id' => $first->id,
        ]);

        $this->actingAs($owner)->putJson($this->url($project, $s, 'story'), ['user_story_id' => $second->id])
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED)
            ->assertJsonPath('data.user_story.slug', $second->slug);
    }

    public function test_detaching_the_story_returns_the_request_to_new(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::PROMOTED,
            'user_story_id' => $story->id,
        ]);

        $this->actingAs($owner)->deleteJson($this->url($project, $s, 'story'))
            ->assertStatus(200)
            ->assertJsonPath('data.status', SubmissionStatus::NEW)
            ->assertJsonPath('data.user_story', null);
    }

    public function test_product_owner_declines_and_reopens_a_request_without_a_story(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'))
            ->assertStatus(200)->assertJsonPath('data.status', SubmissionStatus::DECLINED);
        $this->actingAs($owner)->postJson($this->url($project, $s, 'reopen'))
            ->assertStatus(200)->assertJsonPath('data.status', SubmissionStatus::NEW);
    }

    public function test_decline_stores_an_optional_reason_and_reopen_clears_it(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'), ['reason' => 'Out of scope for now'])
            ->assertOk()
            ->assertJsonPath('data.status', SubmissionStatus::DECLINED)
            ->assertJsonPath('data.decline_reason', 'Out of scope for now');

        $this->actingAs($owner)->postJson($this->url($project, $s, 'reopen'))
            ->assertOk()
            ->assertJsonPath('data.decline_reason', null);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'))
            ->assertOk()
            ->assertJsonPath('data.decline_reason', null);
    }

    public function test_attaching_a_story_to_a_declined_request_drops_the_old_reason(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'), ['reason' => 'Not now']);
        $this->actingAs($owner)->putJson($this->url($project, $s, 'story'), ['user_story_id' => $story->id])
            ->assertOk()
            ->assertJsonPath('data.status', SubmissionStatus::PROMOTED)
            ->assertJsonPath('data.decline_reason', null);
    }

    public function test_decline_reason_must_be_short_text(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'), ['reason' => str_repeat('x', 1001)])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'), ['reason' => ['x']])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertSame(SubmissionStatus::NEW, $s->fresh()->status);
    }

    public function test_the_requester_sees_why_their_request_was_declined(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $requester = $this->member('stakeholder', $project);
        $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $requester->id]);

        $this->actingAs($owner)->postJson($this->url($project, $s, 'decline'), ['reason' => 'Covered by the new sprint page']);

        $this->actingAs($requester)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.decline_reason', 'Covered by the new sprint page');
    }

    public function test_decline_and_reopen_are_refused_while_a_story_is_attached(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::PROMOTED,
            'user_story_id' => $story->id,
        ]);

        foreach (['decline', 'reopen'] as $action) {
            $this->actingAs($owner)->postJson($this->url($project, $s, $action))
                ->assertStatus(422)->assertJsonValidationErrors('user_story_id');
        }

        $this->assertDatabaseHas('submissions', [
            'id' => $s->id,
            'status' => SubmissionStatus::PROMOTED,
            'user_story_id' => $story->id,
        ]);
    }

    public function test_attaching_needs_a_story_on_the_same_project(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $foreign = UserStory::factory()->create();
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->putJson($this->url($project, $s, 'story'), ['user_story_id' => $foreign->id])
            ->assertStatus(422)->assertJsonValidationErrors('user_story_id');
        $this->actingAs($owner)->putJson($this->url($project, $s, 'story'), [])
            ->assertStatus(422)->assertJsonValidationErrors('user_story_id');

        $this->assertDatabaseHas('submissions', [
            'id' => $s->id,
            'status' => SubmissionStatus::NEW,
            'user_story_id' => null,
        ]);
    }

    public function test_admin_can_triage(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($this->admin())->putJson($this->url($project, $s, 'story'), ['user_story_id' => $story->id])
            ->assertStatus(200)->assertJsonPath('data.status', SubmissionStatus::PROMOTED);
    }

    public function test_developers_and_stakeholders_cannot_triage_even_their_own_request(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id]);

        foreach (['developer', 'stakeholder'] as $role) {
            $user = $this->member($role, $project);
            $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $user->id]);

            $this->actingAs($user)->putJson($this->url($project, $s, 'story'), ['user_story_id' => $story->id])->assertStatus(403);
            $this->actingAs($user)->deleteJson($this->url($project, $s, 'story'))->assertStatus(403);
            $this->actingAs($user)->postJson($this->url($project, $s, 'decline'))->assertStatus(403);
            $this->actingAs($user)->postJson($this->url($project, $s, 'reopen'))->assertStatus(403);

            $this->assertDatabaseHas('submissions', [
                'id' => $s->id,
                'status' => SubmissionStatus::NEW,
                'user_story_id' => null,
            ]);
        }
    }

    public function test_patch_refuses_status_and_story(): void
    {
        // Triage has its own endpoints; a content edit must not smuggle it in.
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create(['project_id' => $project->id]);

        $this->actingAs($owner)->patchJson($this->url($project, $s), [
            'status' => SubmissionStatus::DECLINED,
            'user_story_id' => $story->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['status', 'user_story_id']);

        $this->assertDatabaseHas('submissions', [
            'id' => $s->id,
            'status' => SubmissionStatus::NEW,
            'user_story_id' => null,
        ]);
    }

    // --- filters and search -------------------------------------------------

    public function test_search_matches_title_or_body_case_insensitively(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Dark mode please', 'body' => null]);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Other', 'body' => 'We want DARK themes']);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Unrelated', 'body' => 'Nothing here']);

        $titles = $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q=dark")
            ->assertStatus(200)
            ->json('data.*.title');

        $this->assertEqualsCanonicalizing(['Dark mode please', 'Other'], $titles);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->create(['project_id' => $project->id, 'title' => '100% broken']);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Fully broken']);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q=".urlencode('100%'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', '100% broken');

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q=_")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_filters_and_search_combine(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->bug()->create(['project_id' => $project->id, 'title' => 'Login bug', 'status' => SubmissionStatus::DECLINED]);
        Submission::factory()->bug()->create(['project_id' => $project->id, 'title' => 'Login bug again']);
        Submission::factory()->feature()->create(['project_id' => $project->id, 'title' => 'Login with SSO']);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q=login&type=bug&status=new")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Login bug again');
    }

    public function test_search_never_widens_a_non_owners_view(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id, 'title' => 'Mine: login']);
        Submission::factory()->create(['project_id' => $project->id, 'title' => 'Theirs: login']);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions?q=login")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Mine: login');
    }

    public function test_active_status_lists_new_and_promoted_requests_only(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        foreach (SubmissionStatus::all() as $status) {
            Submission::factory()->create(['project_id' => $project->id, 'status' => $status, 'title' => $status]);
        }

        $titles = $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?status=active")
            ->assertOk()
            ->json('data.*.title');

        $this->assertEqualsCanonicalizing([SubmissionStatus::NEW, SubmissionStatus::PROMOTED], $titles);
    }

    public function test_active_status_never_widens_a_non_owners_view(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $bob = $this->member('stakeholder', $project);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $bob->id]);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions?status=active")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $alice->id);
    }

    public function test_index_pages_when_asked(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->count(5)->create(['project_id' => $project->id]);
        $url = "/api/projects/{$project->slug}/submissions";

        $this->actingAs($owner)->getJson("{$url}?page=1&per_page=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.can_create', true);

        $this->actingAs($owner)->getJson("{$url}?page=3&per_page=2")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 3);
    }

    public function test_index_without_a_page_returns_the_full_list_unpaged(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->count(25)->create(['project_id' => $project->id]);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonMissingPath('meta.total');
    }

    public function test_paging_counts_only_what_the_viewer_may_see_after_filters(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        Submission::factory()->count(3)->create(['project_id' => $project->id, 'user_id' => $alice->id]);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id, 'status' => SubmissionStatus::DECLINED]);
        Submission::factory()->count(4)->create(['project_id' => $project->id]);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions?status=active&page=1&per_page=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_paging_rejects_a_bad_page_or_page_size(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $url = "/api/projects/{$project->slug}/submissions";

        $this->actingAs($owner)->getJson("{$url}?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->actingAs($owner)->getJson("{$url}?page=1&per_page=101")->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_empty_or_non_text_filters_are_ignored(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Submission::factory()->count(2)->create(['project_id' => $project->id]);

        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q=&status=&type=")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Non-text values are ignored too, rather than breaking the query.
        $this->actingAs($owner)->getJson("/api/projects/{$project->slug}/submissions?q[]=x&status[]=new")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }
}
