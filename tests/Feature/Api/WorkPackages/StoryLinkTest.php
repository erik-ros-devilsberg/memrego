<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A work package can link to the story it delivers, which must be one of its
 * sprint's stories. The link is optional: sent as a story slug, cleared with null.
 */
class StoryLinkTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    private function sprintWithStory(Project $project, string $slug = '01-login'): array
    {
        $sprint = $this->sprint($project);
        $story = UserStory::factory()->create(['project_id' => $project->id, 'slug' => $slug, 'title' => 'Login']);
        $sprint->stories()->attach($story->id);

        return [$sprint, $story];
    }

    public function test_a_work_package_is_created_linked_to_a_story_of_its_sprint(): void
    {
        $project = Project::factory()->create();
        [$sprint, $story] = $this->sprintWithStory($project);

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), [
                'title' => 'Build the form', 'story' => '01-login',
            ])
            ->assertCreated()
            ->assertJsonPath('data.story.slug', '01-login')
            ->assertJsonPath('data.story.title', 'Login');

        $this->assertDatabaseHas('work_packages', ['title' => 'Build the form', 'user_story_id' => $story->id]);
    }

    public function test_without_a_story_the_link_is_empty(): void
    {
        $project = Project::factory()->create();

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $this->sprint($project))), [
                'title' => 'Chore',
            ])
            ->assertCreated()
            ->assertJsonPath('data.story', null);
    }

    public function test_only_a_story_of_the_same_sprint_can_be_linked(): void
    {
        $project = Project::factory()->create();
        [$sprint] = $this->sprintWithStory($project);
        UserStory::factory()->create(['project_id' => $project->id, 'slug' => '02-not-in-sprint']);
        [, $elsewhere] = $this->sprintWithStory(Project::factory()->create(), '03-other-project');
        $developer = $this->member('developer', $project);

        foreach (['02-not-in-sprint', $elsewhere->slug, '99-nope'] as $slug) {
            $this->actingAs($developer)
                ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), [
                    'title' => 'Nope', 'story' => $slug,
                ])
                ->assertStatus(422)->assertJsonValidationErrors('story');
        }

        $this->assertDatabaseCount('work_packages', 0);
    }

    public function test_the_link_can_be_changed_and_cleared(): void
    {
        $project = Project::factory()->create();
        [$sprint, $story] = $this->sprintWithStory($project);
        $other = UserStory::factory()->create(['project_id' => $project->id, 'slug' => '02-signup']);
        $sprint->stories()->attach($other->id);
        $workPackage = $this->workPackage($sprint, ['user_story_id' => $story->id]);
        $developer = $this->member('developer', $project);
        $url = route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage));

        $this->actingAs($developer)->patchJson($url, ['story' => '02-signup'])
            ->assertOk()->assertJsonPath('data.story.slug', '02-signup');

        $this->actingAs($developer)->patchJson($url, ['story' => null])
            ->assertOk()->assertJsonPath('data.story', null);

        $this->assertNull($workPackage->fresh()->user_story_id);
    }

    public function test_a_stakeholder_cannot_change_the_link(): void
    {
        $project = Project::factory()->create();
        [$sprint, $story] = $this->sprintWithStory($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('stakeholder', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), [
                'story' => $story->slug,
            ])
            ->assertForbidden();

        $this->assertNull($workPackage->fresh()->user_story_id);
    }

    public function test_the_sprint_list_shows_each_work_packages_story(): void
    {
        $project = Project::factory()->create();
        [$sprint, $story] = $this->sprintWithStory($project);
        $this->workPackage($sprint, ['position' => 1, 'user_story_id' => $story->id]);
        $this->workPackage($sprint, ['position' => 2]);

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertOk()
            ->assertJsonPath('data.0.story.slug', '01-login')
            ->assertJsonPath('data.1.story', null);
    }

    public function test_an_agent_links_a_story_and_sees_its_slug(): void
    {
        $project = Project::factory()->create();
        [$sprint] = $this->sprintWithStory($project);
        $token = $this->bearer($this->member('developer', $project), $project);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/agent/v1/projects/{$project->slug}/sprints/{$sprint->slug}/work-packages", [
                'title' => 'Build the form', 'story' => '01-login',
            ])
            ->assertCreated()
            ->assertJsonPath('data.story', '01-login');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/agent/v1/projects/{$project->slug}/work-packages")
            ->assertOk()
            ->assertJsonPath('data.0.story', '01-login');
    }
}
