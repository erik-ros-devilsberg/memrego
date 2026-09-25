<?php

namespace Tests\Unit\Models;

use App\Models\SprintStatus;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Sprint status value set. No DB, no HTTP.
 *
 * SprintStatus is intentionally NOT a state machine — any status may follow any
 * other so a mistake is trivial to correct. The only rules that exist are: the
 * value must be one of a fixed set, and a plain write may set anything except
 * `approved` and `done`, which only their human-only endpoints (approve,
 * sign-off) reach. Those are the two things we pin.
 */
class SprintStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_six_known_statuses(): void
    {
        $this->assertSame(
            ['proposed', 'approved', 'in_progress', 'review', 'done', 'cancelled'],
            SprintStatus::all(),
        );
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('proposed', SprintStatus::PROPOSED);
        $this->assertSame('approved', SprintStatus::APPROVED);
        $this->assertSame('in_progress', SprintStatus::IN_PROGRESS);
        $this->assertSame('review', SprintStatus::REVIEW);
        $this->assertSame('done', SprintStatus::DONE);
        $this->assertSame('cancelled', SprintStatus::CANCELLED);
    }

    public function test_assignable_is_all_statuses_except_approved_and_done(): void
    {
        $assignable = SprintStatus::assignable();

        // Approval and sign-off are the human-only gates: a plain write never
        // reaches them.
        $this->assertNotContains(SprintStatus::APPROVED, $assignable);
        $this->assertNotContains(SprintStatus::DONE, $assignable);

        // It is otherwise the full set, order preserved.
        $this->assertSame(
            ['proposed', 'in_progress', 'review', 'cancelled'],
            $assignable,
        );
    }

    public function test_every_assignable_value_is_a_real_status(): void
    {
        foreach (SprintStatus::assignable() as $status) {
            $this->assertContains($status, SprintStatus::all());
        }
    }
}
