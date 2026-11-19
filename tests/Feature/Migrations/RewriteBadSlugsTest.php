<?php

namespace Tests\Feature\Migrations;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\UserStory;
use App\Support\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Slugs stored before the format rule are rewritten into it, staying unique:
 * projects across the hub, stories and sprints within their project.
 */
class RewriteBadSlugsTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_11_19_120000_rewrite_bad_slugs.php');
        $migration->up();
    }

    public function test_bad_slugs_are_rewritten_and_good_ones_left_alone(): void
    {
        $good = Project::factory()->create(['slug' => 'good-one']);
        $bad = Project::factory()->create(['slug' => 'Bad_One']);
        $story = UserStory::factory()->create(['project_id' => $good->id, 'slug' => '%2e%2e%2fusers%2f7%3f']);
        $sprint = Sprint::factory()->create(['project_id' => $good->id, 'slug' => 'Week 1']);
        $fine = UserStory::factory()->create(['project_id' => $good->id, 'slug' => '1-fine']);

        $this->migrate();

        $this->assertSame('good-one', $good->fresh()?->slug);
        $this->assertSame('bad-one', $bad->fresh()?->slug);
        $this->assertSame('1-fine', $fine->fresh()?->slug);
        $this->assertMatchesRegularExpression(Slug::PATTERN, (string) $story->fresh()?->slug);
        $this->assertSame('week-1', $sprint->fresh()?->slug);
    }

    public function test_a_rewrite_never_collides(): void
    {
        $project = Project::factory()->create(['slug' => 'alpha']);
        Project::factory()->create(['slug' => 'Alpha_']);
        UserStory::factory()->create(['project_id' => $project->id, 'slug' => 'one-story']);
        $clash = UserStory::factory()->create(['project_id' => $project->id, 'slug' => 'One_Story']);
        $other = Project::factory()->create(['slug' => 'beta']);
        $elsewhere = UserStory::factory()->create(['project_id' => $other->id, 'slug' => 'One Story']);

        $this->migrate();

        $this->assertSame(2, Project::whereIn('slug', ['alpha', 'alpha-2'])->count());
        $this->assertSame('one-story-2', $clash->fresh()?->slug);
        $this->assertSame('one-story', $elsewhere->fresh()?->slug);
    }

    public function test_a_slug_with_nothing_usable_falls_back_to_the_kind_and_id(): void
    {
        $project = Project::factory()->create(['slug' => '---']);

        $this->migrate();

        $this->assertSame("project-{$project->id}", $project->fresh()?->slug);
        $this->assertSame(0, DB::table('projects')->where('slug', 'not regexp', '^[a-z0-9]+(-[a-z0-9]+)*$')->count());
    }
}
