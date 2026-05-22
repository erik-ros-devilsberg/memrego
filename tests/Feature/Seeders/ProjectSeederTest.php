<?php

namespace Tests\Feature\Seeders;

use App\Models\Project;
use Database\Seeders\ProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_the_initial_projects(): void
    {
        $this->seed(ProjectSeeder::class);

        $this->assertSame(8, Project::count());

        foreach (['devilsberg-com', 'kopplr-werkt', '1m-news', 'crew-craft', 'devilsberg-os', 'db-content-machine', 'dcree', 'sollicitatie-machine'] as $slug) {
            $this->assertTrue(Project::where('slug', $slug)->exists(), "Missing project: {$slug}");
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ProjectSeeder::class);
        $this->seed(ProjectSeeder::class);

        $this->assertSame(8, Project::count());
    }
}
