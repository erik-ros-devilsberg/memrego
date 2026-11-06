<?php

namespace Tests\Unit\Models;

use App\Models\Project;
use App\Models\Repository;
use App\Models\Sprint;
use App\Models\WorkPackage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_project_lists_its_repositories_by_name(): void
    {
        $project = Project::factory()->create();
        Repository::factory()->for($project)->create(['name' => 'web']);
        Repository::factory()->for($project)->create(['name' => 'api']);
        Repository::factory()->create(['name' => 'elsewhere']);

        $this->assertSame(['api', 'web'], $project->repositories->pluck('name')->all());
    }

    public function test_a_name_is_unique_within_its_project_only(): void
    {
        $project = Project::factory()->create();
        Repository::factory()->for($project)->create(['name' => 'api']);
        Repository::factory()->create(['name' => 'api']);

        $this->expectException(QueryException::class);

        Repository::factory()->for($project)->create(['name' => 'api']);
    }

    public function test_a_work_package_references_a_repository(): void
    {
        $sprint = Sprint::factory()->create();
        $repository = Repository::factory()->for($sprint->project)->create();
        $workPackage = WorkPackage::factory()->for($sprint)->create(['repository_id' => $repository->id]);

        $this->assertTrue($workPackage->repository->is($repository));
        $this->assertTrue($repository->workPackages->first()->is($workPackage));
    }

    public function test_a_work_package_may_have_no_repository(): void
    {
        $this->assertNull(WorkPackage::factory()->create()->repository);
    }

    public function test_deleting_a_project_takes_its_repositories_and_work_along(): void
    {
        $sprint = Sprint::factory()->create();
        $repository = Repository::factory()->for($sprint->project)->create();
        WorkPackage::factory()->for($sprint)->create(['repository_id' => $repository->id]);

        $sprint->project->delete();

        $this->assertSame(0, Repository::count());
        $this->assertSame(0, WorkPackage::count());
    }

    public function test_the_project_no_longer_has_a_repo_url(): void
    {
        $this->assertFalse(Schema::hasColumn('projects', 'repo_url'));
    }
}
