<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Acceptance criteria became a list of items. The migration's conversion is
 * driven directly: running its schema change inside a test would commit the
 * test's transaction (MariaDB commits on DDL).
 */
class AcceptanceCriteriaItemsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_10_29_120000_acceptance_criteria_as_items.php');
    }

    public function test_each_line_becomes_an_item_without_its_list_marker(): void
    {
        $this->assertSame(
            ['Works', 'Is fast', 'Is tested', 'Is documented', 'Ships', 'Plain line'],
            $this->migration()->items("- Works\n* Is fast\n\n1. Is tested\n  - [ ] Is documented  \r\n- [x] Ships\nPlain line"),
        );
    }

    public function test_empty_or_missing_text_becomes_an_empty_list(): void
    {
        $this->assertSame([], $this->migration()->items("  \n"));
        $this->assertSame([], $this->migration()->items(null));
    }

    public function test_down_writes_the_items_back_as_a_markdown_list(): void
    {
        $this->assertSame("- Works\n- Is fast", $this->migration()->text(['Works', 'Is fast']));
        $this->assertNull($this->migration()->text([]));
    }

    public function test_a_story_stores_its_criteria_as_a_list(): void
    {
        $story = UserStory::factory()->create(['acceptance_criteria' => ['Works', 'Is fast']]);

        $this->assertSame(['Works', 'Is fast'], $story->fresh()->acceptance_criteria);
    }

    public function test_a_new_story_has_no_criteria(): void
    {
        $project = Project::factory()->create();
        $story = $project->stories()->create(['slug' => 'bare', 'title' => 'Bare', 'status' => 'backlog']);

        $this->assertSame([], $story->acceptance_criteria);
        $this->assertSame([], $story->fresh()->acceptance_criteria);
    }
}
