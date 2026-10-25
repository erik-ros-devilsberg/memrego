<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A work package's details: a title, a markdown description, a checklist of
 * {text, done} items and one of the project's module tags, written on create
 * and update. `text` is still taken as the title, for older hub CLIs.
 */
class DetailsTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public function test_a_work_package_is_created_with_its_details(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api', 'sprints']]);
        $sprint = $this->sprint($project);

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), [
                'title' => 'Modal',
                'description' => "Line one\n\nLine two",
                'checklist' => [['text' => 'Open it', 'done' => true], ['text' => 'Close it', 'done' => false]],
                'module' => 'sprints',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Modal')
            ->assertJsonPath('data.description', "Line one\n\nLine two")
            ->assertJsonPath('data.checklist', [['text' => 'Open it', 'done' => true], ['text' => 'Close it', 'done' => false]])
            ->assertJsonPath('data.module', 'sprints')
            ->assertJsonPath('data.comment_count', 0);
    }

    public function test_a_new_work_package_has_an_empty_checklist_and_no_module(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), ['title' => 'Plain'])
            ->assertCreated()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.checklist', [])
            ->assertJsonPath('data.module', null);
    }

    public function test_text_is_taken_as_the_title_for_older_clients(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $dev = $this->member('developer', $project);

        $id = $this->actingAs($dev)
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), ['text' => 'Old style'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Old style')
            ->json('data.id');

        $this->actingAs($dev)
            ->patchJson(route('api.projects.sprints.work-packages.update', ['project' => $project->slug, 'sprint' => $sprint->slug, 'workPackage' => $id]), ['text' => 'Still old'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Still old');
    }

    public function test_details_are_updated_and_cleared(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api']]);
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['description' => 'Old', 'module' => 'api', 'checklist' => [['text' => 'A', 'done' => false]]]);
        $url = route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage));
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)->patchJson($url, ['checklist' => [['text' => 'A', 'done' => true], ['text' => 'B', 'done' => false]]])
            ->assertOk()
            ->assertJsonPath('data.checklist', [['text' => 'A', 'done' => true], ['text' => 'B', 'done' => false]])
            ->assertJsonPath('data.description', 'Old');

        $this->actingAs($dev)->patchJson($url, ['description' => null, 'module' => null, 'checklist' => []])
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.module', null)
            ->assertJsonPath('data.checklist', []);
    }

    public function test_the_module_must_be_one_of_the_projects_tags(): void
    {
        $project = Project::factory()->create(['module_tags' => ['api']]);
        $sprint = $this->sprint($project);

        $this->actingAs($this->member('developer', $project))
            ->postJson(route('api.projects.sprints.work-packages.store', $this->params($project, $sprint)), ['title' => 'X', 'module' => 'ui'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('module');
    }

    public function test_checklist_items_need_text_and_a_done_flag(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $url = route('api.projects.sprints.work-packages.store', $this->params($project, $sprint));
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)->postJson($url, ['title' => 'X', 'checklist' => [['text' => '', 'done' => false]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('checklist.0.text');
        $this->actingAs($dev)->postJson($url, ['title' => 'X', 'checklist' => [['text' => 'A']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('checklist.0.done');
    }

    // Ticking an item is an edit like any other: a stakeholder never gets that far.
    public function test_stakeholder_cannot_change_the_checklist(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('stakeholder', $project))
            ->patchJson(route('api.projects.sprints.work-packages.update', $this->params($project, $sprint, $workPackage)), ['checklist' => []])
            ->assertForbidden();
    }
}
