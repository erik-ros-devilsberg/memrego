<?php

namespace Tests\Feature\Migrations;

use Tests\TestCase;

/**
 * A story linked to several sprints keeps one when the link becomes
 * `user_stories.sprint_id`: the running sprint, otherwise the newest proposed
 * one, otherwise the newest. Links the story already left (returned at close,
 * or in a cancelled sprint) are not kept. The rule is the migration's `keep()`,
 * tested on its own: the schema change itself would end the test transaction.
 */
class StoryOneSprintMigrationTest extends TestCase
{
    /** @return object{keep: callable} */
    private function migration(): object
    {
        return require database_path('migrations/2026_12_04_100000_give_stories_one_sprint.php');
    }

    /**
     * @param  array<int, array{0: int, 1: string, 2?: string|null}>  $links  sprint id, sprint status, outcome
     */
    private function keep(array $links): ?int
    {
        return $this->migration()->keep(array_map(fn (array $link) => (object) [
            'sprint_id' => $link[0],
            'status' => $link[1],
            'outcome' => $link[2] ?? null,
        ], $links));
    }

    public function test_the_running_sprint_wins(): void
    {
        $this->assertSame(2, $this->keep([[1, 'done'], [2, 'in_progress'], [3, 'proposed']]));
        $this->assertSame(2, $this->keep([[1, 'done'], [2, 'review'], [3, 'proposed']]));
    }

    public function test_otherwise_the_newest_proposed_sprint(): void
    {
        $this->assertSame(3, $this->keep([[1, 'proposed'], [3, 'proposed'], [4, 'done']]));
    }

    public function test_otherwise_the_newest_sprint(): void
    {
        $this->assertSame(4, $this->keep([[1, 'done', 'accepted'], [4, 'done']]));
        $this->assertSame(7, $this->keep([[7, 'done', 'accepted']]));
    }

    public function test_links_the_story_left_are_not_kept(): void
    {
        $this->assertNull($this->keep([[1, 'done', 'returned'], [2, 'cancelled']]));
        $this->assertSame(1, $this->keep([[1, 'done', 'accepted'], [2, 'done', 'returned']]));
        $this->assertNull($this->keep([]));
    }
}
