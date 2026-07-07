<?php

namespace Tests\Unit\Models;

use App\Models\SprintStatus;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Sprint status value set. No DB, no HTTP.
 *
 * SprintStatus is intentionally NOT a state machine — any status may follow any
 * other so a mistake is trivial to correct. The only rules that exist are: the
 * value must be one of a fixed set, and an agent token may set anything except
 * `approved` (approval is a human-only act). Those are the two things we pin.
 */
class SprintStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_five_known_statuses(): void
    {
        $this->assertSame(
            ['proposed', 'approved', 'in_progress', 'done', 'cancelled'],
            SprintStatus::all(),
        );
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('proposed', SprintStatus::PROPOSED);
        $this->assertSame('approved', SprintStatus::APPROVED);
        $this->assertSame('in_progress', SprintStatus::IN_PROGRESS);
        $this->assertSame('done', SprintStatus::DONE);
        $this->assertSame('cancelled', SprintStatus::CANCELLED);
    }

    public function test_agent_assignable_is_all_statuses_except_approved(): void
    {
        $assignable = SprintStatus::agentAssignable();

        // Approval is the human-only gate — it must never be agent-assignable.
        $this->assertNotContains(SprintStatus::APPROVED, $assignable);

        // It is otherwise the full set, order preserved.
        $this->assertSame(
            ['proposed', 'in_progress', 'done', 'cancelled'],
            $assignable,
        );
    }

    public function test_every_agent_assignable_value_is_a_real_status(): void
    {
        foreach (SprintStatus::agentAssignable() as $status) {
            $this->assertContains($status, SprintStatus::all());
        }
    }
}
