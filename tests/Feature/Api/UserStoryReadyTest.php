<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ready is a story status a product owner gives on the human surface: the story
 * is ready for implementation, and it stays so until someone says otherwise.
 */
class UserStoryReadyTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function url(UserStory $story): string
    {
        return route('projects.stories.update', [$story->project, $story]);
    }

    /** @return array<string, array{string}> */
    public static function movesToReady(): array
    {
        return ['backlog' => [UserStoryStatus::BACKLOG], 'shaping' => [UserStoryStatus::SHAPING]];
    }

    #[DataProvider('movesToReady')]
    public function test_a_product_owner_marks_a_story_ready(UserStoryStatus $from): void
    {
        $story = UserStory::factory()->create(['status' => $from]);

        $this->actingAs($this->member('product-owner', $story->project))
            ->patchJson($this->url($story), ['status' => UserStoryStatus::READY])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::READY);
    }

    public function test_a_product_owner_takes_the_mark_away(): void
    {
        $story = UserStory::factory()->create(['status' => UserStoryStatus::READY]);

        $this->actingAs($this->member('product-owner', $story->project))
            ->patchJson($this->url($story), ['status' => UserStoryStatus::BACKLOG])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::BACKLOG);
    }

    /** @return array<string, array{string}> */
    public static function otherRoles(): array
    {
        return ['developer' => ['developer'], 'stakeholder' => ['stakeholder']];
    }

    #[DataProvider('otherRoles')]
    public function test_no_other_role_marks_a_story_ready(string $role): void
    {
        $story = UserStory::factory()->create(['status' => UserStoryStatus::BACKLOG]);

        $this->actingAs($this->member($role, $story->project))
            ->patchJson($this->url($story), ['status' => UserStoryStatus::READY])
            ->assertForbidden();

        $this->assertSame(UserStoryStatus::BACKLOG, $story->fresh()->status);
    }

    public function test_editing_a_ready_story_leaves_it_ready(): void
    {
        $story = UserStory::factory()->create(['status' => UserStoryStatus::READY]);

        $this->actingAs($this->member('product-owner', $story->project))
            ->patchJson($this->url($story), ['title' => 'Sharper', 'description' => 'Reworded', 'acceptance_criteria' => ['A new one']])
            ->assertOk()
            ->assertJsonPath('data.status', UserStoryStatus::READY);
    }

    public function test_a_done_story_cannot_jump_to_ready(): void
    {
        $story = UserStory::factory()->create(['status' => UserStoryStatus::DONE]);

        $this->actingAs($this->member('product-owner', $story->project))
            ->patchJson($this->url($story), ['status' => UserStoryStatus::READY])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_the_list_narrows_to_ready_and_active_includes_it(): void
    {
        $project = Project::factory()->create();
        $ready = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::READY]);
        UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::BACKLOG]);
        UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $user = $this->member('developer', $project);
        $index = route('projects.stories.index', $project);

        $this->actingAs($user)->getJson("{$index}?status=ready")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $ready->slug);
        $this->actingAs($user)->getJson("{$index}?status=active")
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_project_card_counts_a_ready_story_as_active(): void
    {
        $project = Project::factory()->create();
        UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::READY]);

        $this->actingAs($this->member('developer', $project))->getJson(route('api.projects.show', $project))
            ->assertOk()
            ->assertJsonPath('data.counts.stories', 1);
    }
}
