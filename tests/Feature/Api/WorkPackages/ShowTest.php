<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use App\Models\WorkPackageStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One work package, gated like the index, so a notification fetches only the
 * work package it names; its sprint row comes along.
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public function test_unauthenticated_returns_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $this->workPackage($sprint))))
            ->assertUnauthorized();
    }

    public function test_a_member_who_sees_sprints_gets_the_work_package_and_its_sprint_row(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint, ['title' => 'Build the form', 'status' => WorkPackageStatus::DONE]);

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $workPackage)))
            ->assertOk()
            ->assertJsonPath('data.id', $workPackage->id)
            ->assertJsonPath('data.title', 'Build the form')
            ->assertJsonPath('data.can.update', true)
            ->assertJsonPath('sprint.id', $sprint->id)
            ->assertJsonPath('sprint.work_packages_count', 1)
            ->assertJsonPath('sprint.work_packages_done_count', 1);
    }

    // As the index: a stakeholder sees no work package (403), an outsider not even the project (404).
    public function test_a_stakeholder_gets_403_and_an_outsider_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $url = route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $workPackage));

        $this->actingAs($this->member('stakeholder', $project))->getJson($url)->assertForbidden();
        $this->actingAs($this->outsider())->getJson($url)->assertNotFound();
    }

    public function test_a_work_package_of_another_sprint_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $elsewhere = $this->workPackage($this->sprint($project));

        $this->actingAs($this->member('developer', $project))
            ->getJson(route('api.projects.sprints.work-packages.show', $this->params($project, $sprint, $elsewhere)))
            ->assertNotFound();
    }
}
