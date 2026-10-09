<?php

namespace Tests\Unit\Models;

use App\Models\Sprint;
use Tests\TestCase;

/**
 * Pure attribute tests for Sprint — no DB (no RefreshDatabase). The app is
 * booted so casts resolve, but nothing is persisted.
 */
class SprintTest extends TestCase
{
    public function test_tasks_are_no_longer_a_sprint_attribute(): void
    {
        // Tasks became their own `work_packages` resource; a legacy `tasks`
        // array on a sprint write is not mass-assignable.
        $sprint = new Sprint(['tasks' => [['text' => 'Write the test', 'done' => true]]]);

        $this->assertArrayNotHasKey('tasks', $sprint->getAttributes());
    }

    public function test_acceptance_criteria_are_no_longer_a_sprint_attribute(): void
    {
        // The project's Definition of Done replaced sprint criteria; a legacy
        // `acceptance_criteria` array on a sprint write is not mass-assignable.
        $sprint = new Sprint(['acceptance_criteria' => [['text' => 'It works', 'done' => false]]]);

        $this->assertArrayNotHasKey('acceptance_criteria', $sprint->getAttributes());
    }
}
