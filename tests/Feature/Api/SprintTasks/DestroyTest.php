<?php

namespace Tests\Feature\Api\SprintTasks;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;
    use SprintTaskHelpers;

    public static function nonDeleters(): array
    {
        return ['developer' => ['developer'], 'stakeholder' => ['stakeholder']];
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->deleteJson(route('api.projects.sprints.tasks.destroy', $this->params($project, $sprint, $this->task($sprint))))
            ->assertUnauthorized();
    }

    public function test_product_owner_deletes_only_the_addressed_task(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $task = $this->task($sprint);
        $keep = $this->task($sprint);

        $this->actingAs($this->member('product-owner', $project))
            ->deleteJson(route('api.projects.sprints.tasks.destroy', $this->params($project, $sprint, $task)))
            ->assertNoContent();

        $this->assertDatabaseMissing('sprint_tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('sprint_tasks', ['id' => $keep->id]);
    }

    public function test_admin_deletes(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->admin())
            ->deleteJson(route('api.projects.sprints.tasks.destroy', $this->params($project, $sprint, $this->task($sprint))))
            ->assertNoContent();
    }

    #[DataProvider('nonDeleters')]
    public function test_other_roles_get_403(string $role): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->actingAs($this->member($role, $project))
            ->deleteJson(route('api.projects.sprints.tasks.destroy', $this->params($project, $sprint, $this->task($sprint))))
            ->assertForbidden();

        $this->assertDatabaseCount('sprint_tasks', 1);
    }

    public function test_task_of_another_project_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $owner = $this->member('product-owner', $project);
        $foreignTask = $this->task($this->sprint(Project::factory()->create()));

        $this->actingAs($owner)
            ->deleteJson(route('api.projects.sprints.tasks.destroy', $this->params($project, $sprint, $foreignTask)))
            ->assertNotFound();

        $this->assertDatabaseHas('sprint_tasks', ['id' => $foreignTask->id]);
    }
}
