<?php

namespace Tests\Unit\Models;

use App\Models\SprintStatus;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Sprint status value set. No DB, no HTTP.
 *
 * SprintStatus is intentionally NOT a state machine — a mistake is trivial to
 * correct. The rules that exist: the value must be one of a fixed set, a plain
 * write never sets `done` (only close reaches it), and a plain write never
 * starts a sprint (only approve does; enforced on the write requests).
 */
class SprintStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_five_known_statuses(): void
    {
        $this->assertSame(
            ['proposed', 'in_progress', 'review', 'done', 'cancelled'],
            SprintStatus::all(),
        );
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('proposed', SprintStatus::PROPOSED);
        $this->assertSame('in_progress', SprintStatus::IN_PROGRESS);
        $this->assertSame('review', SprintStatus::REVIEW);
        $this->assertSame('done', SprintStatus::DONE);
        $this->assertSame('cancelled', SprintStatus::CANCELLED);
    }

    public function test_approved_is_no_longer_a_status(): void
    {
        // Approving a plan starts the sprint: there is no waiting state.
        $this->assertNotContains('approved', SprintStatus::all());
        $this->assertFalse(defined(SprintStatus::class.'::APPROVED'));
    }

    public function test_assignable_is_all_statuses_except_done(): void
    {
        // Closing is the human-only gate that reaches done.
        $this->assertSame(
            ['proposed', 'in_progress', 'review', 'cancelled'],
            SprintStatus::assignable(),
        );
    }

    public function test_started_is_running_and_ready_for_review(): void
    {
        $this->assertSame(['in_progress', 'review'], SprintStatus::started());
    }

    public function test_open_is_proposed_and_started(): void
    {
        $this->assertSame(['proposed', 'in_progress', 'review'], SprintStatus::open());
    }

    public function test_every_assignable_value_is_a_real_status(): void
    {
        foreach (SprintStatus::assignable() as $status) {
            $this->assertContains($status, SprintStatus::all());
        }
    }
}
