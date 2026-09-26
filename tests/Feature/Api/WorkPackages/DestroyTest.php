<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    public static function nonDeleters(): array
    {
        return ['developer' => ['developer'], 'stakeholder' => ['stakeholder']];
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->deleteJson(route('api.projects.sprints.work-packages.destroy', $this->params($project, $sprint, $this->workPackage($sprint))))
            ->assertUnauthorized();
    }

    public function test_product_owner_deletes_only_the_addressed_work_package(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $keep = $this->workPackage($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.sprints.work-packages.destroy', $this->params($project, $sprint, $workPackage)))
            ->assertNoContent();

        $this->assertDatabaseMissing('work_packages', ['id' => $workPackage->id]);
        $this->assertDatabaseHas('work_packages', ['id' => $keep->id]);
    }

    public function test_admin_deletes(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->admin())
            ->deleteJson(route('api.projects.sprints.work-packages.destroy', $this->params($project, $sprint, $this->workPackage($sprint))))
            ->assertNoContent();
    }

    #[DataProvider('nonDeleters')]
    public function test_other_roles_get_403(string $role): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->member($role, $project))
            ->deleteJson(route('api.projects.sprints.work-packages.destroy', $this->params($project, $sprint, $this->workPackage($sprint))))
            ->assertForbidden();

        $this->assertDatabaseCount('work_packages', 1);
    }

    public function test_work_package_of_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $foreignWorkPackage = $this->workPackage($this->sprint(Project::factory()->create()));

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.sprints.work-packages.destroy', $this->params($project, $sprint, $foreignWorkPackage)))
            ->assertNotFound();

        $this->assertDatabaseHas('work_packages', ['id' => $foreignWorkPackage->id]);
    }
}
