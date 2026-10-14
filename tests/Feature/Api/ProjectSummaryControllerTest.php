<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProjectSummaryControllerTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(Project $project): string
    {
        return route('api.projects.summary', $project);
    }

    public function test_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();

        $this->getJson($this->url($project))->assertUnauthorized();
    }

    public function test_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->actingAs($outsider)->getJson($this->url($project))->assertNotFound();
    }

    public function test_requests_to_decide_counts_new_requests_with_split_and_oldest_age(): void
    {
        Carbon::setTestNow('2026-10-07 12:00:00');
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        Submission::factory()->for($project)->bug()->create(['created_at' => now()->subDays(3)]);
        Submission::factory()->for($project)->feature()->create(['created_at' => now()->subDay()]);
        Submission::factory()->for($project)->feature()->create(['status' => SubmissionStatus::DECLINED]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.requests.to_decide', 2)
            ->assertJsonPath('data.requests.bugs', 1)
            ->assertJsonPath('data.requests.features', 1)
            ->assertJsonPath('data.requests.oldest_at', now()->subDays(3)->toJSON())
            ->assertJsonPath('data.requests.can_triage', true);
    }

    public function test_requests_in_progress_and_done_this_week(): void
    {
        Carbon::setTestNow('2026-10-07 12:00:00');
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $story = UserStory::factory()->for($project)->create();

        Submission::factory()->for($project)->count(2)->create(['status' => SubmissionStatus::PROMOTED, 'user_story_id' => $story->id]);
        Submission::factory()->for($project)->create(['status' => SubmissionStatus::DONE, 'updated_at' => now()->subDays(2)]);
        Submission::factory()->for($project)->create(['status' => SubmissionStatus::DONE, 'updated_at' => now()->subDays(10)]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.requests.in_progress', 2)
            ->assertJsonPath('data.requests.done_this_week', 1)
            ->assertJsonPath('data.requests.to_decide', 0)
            ->assertJsonPath('data.requests.oldest_at', null);
    }

    public function test_a_developer_counts_only_their_own_requests_and_cannot_triage(): void
    {
        $project = Project::factory()->create();
        $developer = $this->member('developer', $project);

        Submission::factory()->for($project)->create(['user_id' => $developer->id]);
        Submission::factory()->for($project)->count(3)->create();

        $this->actingAs($developer)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.requests.to_decide', 1)
            ->assertJsonPath('data.requests.can_triage', false);
    }

    public function test_backlog_counts_backlog_and_shaping_stories(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        UserStory::factory()->for($project)->count(2)->create(['status' => UserStoryStatus::BACKLOG]);
        UserStory::factory()->for($project)->create(['status' => UserStoryStatus::SHAPING]);
        UserStory::factory()->for($project)->create(['status' => UserStoryStatus::IN_SPRINT]);
        UserStory::factory()->for($project)->create(['status' => UserStoryStatus::ARCHIVED]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.backlog', 3);
    }

    public function test_sprints_waiting_counts_proposed_and_review(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $developer = $this->member('developer', $project);

        Sprint::factory()->for($project)->create(['status' => SprintStatus::PROPOSED]);
        Sprint::factory()->for($project)->create(['status' => SprintStatus::REVIEW]);
        Sprint::factory()->for($project)->create(['status' => SprintStatus::REVIEW]);
        Sprint::factory()->for($project)->create(['status' => SprintStatus::DONE]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.sprints.to_approve', 1)
            ->assertJsonPath('data.sprints.in_review', 2)
            ->assertJsonPath('data.sprints.can_decide', true);

        $this->actingAs($developer)->getJson($this->url($project))
            ->assertJsonPath('data.sprints.can_decide', false);
    }

    public function test_running_sprint_carries_progress_and_its_stories(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $sprint = Sprint::factory()->for($project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $accepted = UserStory::factory()->for($project)->create(['status' => UserStoryStatus::DONE, 'title' => 'Accepted one']);
        $open = UserStory::factory()->for($project)->create(['status' => UserStoryStatus::IN_SPRINT, 'title' => 'Open one']);
        $sprint->stories()->attach([$accepted->id, $open->id]);

        WorkPackage::factory()->for($sprint)->create(['status' => WorkPackageStatus::DONE]);
        WorkPackage::factory()->for($sprint)->create(['status' => WorkPackageStatus::IN_PROGRESS, 'assignee_id' => $owner->id]);
        WorkPackage::factory()->for($sprint)->count(2)->create();

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.running_sprint.slug', $sprint->slug)
            ->assertJsonPath('data.running_sprint.status', SprintStatus::IN_PROGRESS)
            ->assertJsonPath('data.running_sprint.work_packages', ['total' => 4, 'done' => 1, 'in_progress' => 1, 'open' => 2])
            ->assertJsonMissingPath('data.running_sprint.criteria')
            ->assertJsonPath('data.running_sprint.stories_accepted', 1)
            ->assertJsonCount(2, 'data.running_sprint.stories')
            ->assertJsonPath('data.running_sprint.stories.0.title', 'Accepted one')
            ->assertJsonPath('data.running_sprint.stories.0.status', UserStoryStatus::DONE);
    }

    public function test_running_sprint_stories_carry_their_work_package_counts(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        $sprint = Sprint::factory()->for($project)->create(['status' => SprintStatus::IN_PROGRESS]);
        $busy = UserStory::factory()->for($project)->create(['status' => UserStoryStatus::IN_SPRINT, 'title' => 'A busy one']);
        $idle = UserStory::factory()->for($project)->create(['status' => UserStoryStatus::IN_SPRINT, 'title' => 'B idle one']);
        $sprint->stories()->attach([$busy->id, $idle->id]);

        WorkPackage::factory()->for($sprint)->create(['user_story_id' => $busy->id, 'status' => WorkPackageStatus::DONE]);
        WorkPackage::factory()->for($sprint)->create(['user_story_id' => $busy->id, 'status' => WorkPackageStatus::IN_PROGRESS, 'assignee_id' => $owner->id]);
        WorkPackage::factory()->for($sprint)->create(['user_story_id' => $busy->id]);
        // Loose work counts for the sprint, never for a story.
        WorkPackage::factory()->for($sprint)->create(['status' => WorkPackageStatus::DONE]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.running_sprint.stories.0.work_packages', ['total' => 3, 'done' => 1, 'in_progress' => 1])
            ->assertJsonPath('data.running_sprint.stories.1.work_packages', ['total' => 0, 'done' => 0, 'in_progress' => 0]);
    }

    public function test_running_sprint_prefers_in_progress_over_review(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);

        Sprint::factory()->for($project)->create(['status' => SprintStatus::IN_PROGRESS, 'slug' => 'running-one']);
        Sprint::factory()->for($project)->create(['status' => SprintStatus::REVIEW, 'slug' => 'review-one']);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertJsonPath('data.running_sprint.slug', 'running-one');
    }

    public function test_no_running_sprint_is_null(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        Sprint::factory()->for($project)->create(['status' => SprintStatus::PROPOSED]);

        $this->actingAs($owner)->getJson($this->url($project))
            ->assertOk()
            ->assertJsonPath('data.running_sprint', null);
    }

    public function test_an_agent_token_is_refused(): void
    {
        $project = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $token = $owner->createToken('agent', ["project:{$project->slug}"])->plainTextToken;

        $this->withToken($token)->getJson($this->url($project))->assertForbidden();
    }
}
