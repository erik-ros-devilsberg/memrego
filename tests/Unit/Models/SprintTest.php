<?php

namespace Tests\Unit\Models;

use App\Models\Sprint;
use Tests\TestCase;

/**
 * Pure attribute-cast tests for Sprint — no DB (no RefreshDatabase). The app is
 * booted so casts resolve, but nothing is persisted; we exercise the JSON/array
 * casts by round-tripping in memory.
 */
class SprintTest extends TestCase
{
    public function test_acceptance_criteria_casts_to_and_from_an_array(): void
    {
        $criteria = [['text' => 'It works', 'done' => false]];

        $sprint = new Sprint(['acceptance_criteria' => $criteria]);

        $this->assertSame($criteria, $sprint->acceptance_criteria);
    }

    public function test_tasks_are_no_longer_a_sprint_attribute(): void
    {
        // Tasks moved to their own `sprint_tasks` resource; a legacy `tasks`
        // array on a sprint write is not mass-assignable.
        $sprint = new Sprint(['tasks' => [['text' => 'Write the test', 'done' => true]]]);

        $this->assertArrayNotHasKey('tasks', $sprint->getAttributes());
    }

    public function test_array_cast_columns_accept_null(): void
    {
        $sprint = new Sprint(['acceptance_criteria' => null]);

        $this->assertNull($sprint->acceptance_criteria);
    }

    public function test_array_casts_survive_a_json_encode_decode_round_trip(): void
    {
        // Mimic persistence: the array is JSON-encoded into the attribute, then
        // decoded back on read. Set the raw JSON and confirm the accessor decodes.
        $sprint = new Sprint;
        $sprint->setRawAttributes(['acceptance_criteria' => json_encode([['text' => 'x', 'done' => false]])]);

        $this->assertSame([['text' => 'x', 'done' => false]], $sprint->acceptance_criteria);
    }
}
