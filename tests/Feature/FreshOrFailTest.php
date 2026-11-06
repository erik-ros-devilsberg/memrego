<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreshOrFailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_row_that_still_exists_reads_back_as_a_new_instance(): void
    {
        $project = Project::factory()->create();

        $fresh = $project->freshOrFail();

        $this->assertNotSame($project, $fresh);
        $this->assertTrue($fresh->is($project));
    }

    public function test_a_row_that_is_gone_fails_as_not_found(): void
    {
        $project = Project::factory()->create();
        Project::whereKey($project->id)->delete();

        $this->expectException(ModelNotFoundException::class);

        $project->freshOrFail();
    }
}
