<?php

namespace Tests\Unit\Models;

use App\Models\SprintStatus;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Sprint status enum and its transition map. No DB.
 *
 * A plain write never sets `done` (only close reaches it) and never starts a
 * sprint (only approve does; enforced on the write requests).
 */
class SprintStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_five_known_statuses(): void
    {
        $this->assertSame(
            ['proposed', 'in_progress', 'review', 'done', 'cancelled'],
            SprintStatus::values(SprintStatus::all()),
        );
    }

    public function test_approved_is_no_longer_a_status(): void
    {
        // Approving a plan starts the sprint: there is no waiting state.
        $this->assertNull(SprintStatus::tryFrom('approved'));
    }

    public function test_assignable_is_all_statuses_except_done(): void
    {
        // Closing is the human-only gate that reaches done.
        $this->assertSame(
            ['proposed', 'in_progress', 'review', 'cancelled'],
            SprintStatus::values(SprintStatus::assignable()),
        );
    }

    public function test_started_is_running_and_ready_for_review(): void
    {
        $this->assertSame(['in_progress', 'review'], SprintStatus::values(SprintStatus::started()));
        $this->assertTrue(SprintStatus::REVIEW->isStarted());
        $this->assertFalse(SprintStatus::PROPOSED->isStarted());
    }

    public function test_open_is_proposed_and_started(): void
    {
        $this->assertSame(['proposed', 'in_progress', 'review'], SprintStatus::values(SprintStatus::open()));
    }

    public function test_the_transition_map(): void
    {
        $map = [];
        foreach (SprintStatus::all() as $status) {
            $map[$status->value] = SprintStatus::values($status->transitionsTo());
        }

        $this->assertSame([
            'proposed' => ['in_progress', 'cancelled'],
            'in_progress' => ['proposed', 'review', 'done', 'cancelled'],
            'review' => ['in_progress', 'done', 'cancelled'],
            'done' => [],
            'cancelled' => ['proposed'],
        ], $map);
    }

    public function test_a_move_is_allowed_only_along_the_map_or_in_place(): void
    {
        $this->assertTrue(SprintStatus::PROPOSED->canMoveTo(SprintStatus::IN_PROGRESS));
        $this->assertTrue(SprintStatus::DONE->canMoveTo(SprintStatus::DONE));
        $this->assertFalse(SprintStatus::PROPOSED->canMoveTo(SprintStatus::DONE));
        $this->assertTrue(SprintStatus::CANCELLED->canMoveTo(SprintStatus::PROPOSED));
        $this->assertFalse(SprintStatus::CANCELLED->canMoveTo(SprintStatus::IN_PROGRESS));
        $this->assertFalse(SprintStatus::DONE->canMoveTo(SprintStatus::REVIEW));
    }

    public function test_every_assignable_value_is_a_real_status(): void
    {
        foreach (SprintStatus::assignable() as $status) {
            $this->assertContains($status, SprintStatus::all());
        }
    }
}
