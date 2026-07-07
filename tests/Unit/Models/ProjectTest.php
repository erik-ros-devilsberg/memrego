<?php

namespace Tests\Unit\Models;

use App\Models\Project;
use Tests\TestCase;

/**
 * Pure tests for Project casts and pure helpers — no DB (no RefreshDatabase).
 */
class ProjectTest extends TestCase
{
    public function test_config_casts_to_and_from_an_array(): void
    {
        $config = ['sections' => ['goals', 'stories', 'sprints']];

        $project = new Project(['config' => $config]);

        $this->assertSame($config, $project->config);
    }

    public function test_config_accepts_null(): void
    {
        $this->assertNull((new Project(['config' => null]))->config);
    }

    public function test_is_archived_is_true_only_for_the_archived_status(): void
    {
        $this->assertTrue((new Project(['status' => 'archived']))->isArchived());
        $this->assertFalse((new Project(['status' => 'active']))->isArchived());
        $this->assertFalse((new Project(['status' => 'paused']))->isArchived());
    }

    public function test_route_key_is_the_slug(): void
    {
        // The API binds projects by slug, not id.
        $this->assertSame('slug', (new Project)->getRouteKeyName());
    }
}
