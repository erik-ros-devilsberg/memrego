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

    public function test_a_non_new_submission_is_read_only(): void
    {
        // Forward-looking: once triage sets a submission to promoted/declined it
        // must become read-only. We fabricate that state to prove the guard even
        // though no endpoint reaches it yet.
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        $s = Submission::factory()->create([
            'project_id' => $project->id,
            'user_id' => $alice->id,
            'status' => 'promoted',
        ]);

        $this->actingAs($alice)->patchJson("/api/projects/{$project->slug}/submissions/{$s->id}", [
            'title' => 'Too late',
        ])->assertStatus(403);
    }

    public function test_index_exposes_edit_ability_in_a_can_block(): void
    {
        $project = Project::factory()->create();
        $alice = $this->member('stakeholder', $project);
        Submission::factory()->create(['project_id' => $project->id, 'user_id' => $alice->id]);

        $this->actingAs($alice)->getJson("/api/projects/{$project->slug}/submissions")
            ->assertStatus(200)
            ->assertJsonPath('meta.can_create', true)
            ->assertJsonPath('data.0.can.update', true);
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

    public function test_the_human_surface_cannot_set_the_covering_story(): void
    {
        // Linking is triage, and the human API has no triage — the field is
        // simply not part of its contract, so it is dropped rather than applied.
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $s = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $owner->id]);

        $this->actingAs($owner)->patchJson("/api/projects/{$project->slug}/submissions/{$s->id}", [
            'user_story_id' => $story->id,
        ])->assertStatus(200);

        $this->assertDatabaseHas('submissions', [
            'id' => $s->id,
            'user_story_id' => null,
        ]);
    }
}
