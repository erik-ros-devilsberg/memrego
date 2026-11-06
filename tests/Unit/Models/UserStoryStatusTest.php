<?php

namespace Tests\Unit\Models;

use App\Models\UserStoryStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the UserStory status set and its transition guard. No DB.
 *
 * This is the only real state machine in the domain. Transitions are constrained
 * so a story cannot silently regress out of `done` — leaving `done` for an active
 * state requires the explicit `reopen` flag. We test every legal transition, all
 * same-status no-ops, a broad set of illegal ones, and both sides of the reopen
 * branch. The illegal/edge cases deliberately outnumber the happy ones.
 */
class UserStoryStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_known_statuses(): void
    {
        $this->assertSame(
            ['backlog', 'shaping', 'ready', 'in_sprint', 'done', 'archived'],
            UserStoryStatus::all(),
        );
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('backlog', UserStoryStatus::BACKLOG);
        $this->assertSame('shaping', UserStoryStatus::SHAPING);
        $this->assertSame('in_sprint', UserStoryStatus::IN_SPRINT);
        $this->assertSame('done', UserStoryStatus::DONE);
        $this->assertSame('archived', UserStoryStatus::ARCHIVED);
    }

    /**
     * Every edge present in the transition map must be allowed.
     *
     * @return array<string, array{string, string}>
     */
    public static function legalTransitions(): array
    {
        return [
            'backlog → shaping' => ['backlog', 'shaping'],
            'backlog → in_sprint' => ['backlog', 'in_sprint'],
            'backlog → archived' => ['backlog', 'archived'],
            'shaping → backlog' => ['shaping', 'backlog'],
            'shaping → in_sprint' => ['shaping', 'in_sprint'],
            'shaping → archived' => ['shaping', 'archived'],
            'in_sprint → shaping' => ['in_sprint', 'shaping'],
            'in_sprint → done' => ['in_sprint', 'done'],
            'in_sprint → backlog' => ['in_sprint', 'backlog'],
            'in_sprint → archived' => ['in_sprint', 'archived'],
            'done → archived' => ['done', 'archived'],
            'archived → backlog' => ['archived', 'backlog'],
        ];
    }

    #[DataProvider('legalTransitions')]
    public function test_legal_transitions_are_allowed(string $from, string $to): void
    {
        $this->assertTrue(
            UserStoryStatus::canTransition($from, $to),
            "expected {$from} → {$to} to be allowed",
        );
    }

    #[DataProvider('allStatuses')]
    public function test_same_status_is_always_a_legal_no_op(string $status): void
    {
        $this->assertTrue(UserStoryStatus::canTransition($status, $status));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allStatuses(): array
    {
        return [
            'backlog' => ['backlog'],
            'shaping' => ['shaping'],
            'in_sprint' => ['in_sprint'],
            'done' => ['done'],
            'archived' => ['archived'],
        ];
    }

    /**
     * Transitions that are NOT edges in the map, so must be refused.
     *
     * @return array<string, array{string, string}>
     */
    public static function illegalTransitions(): array
    {
        return [
            // You cannot jump straight to done from a non-execution state.
            'backlog → done' => ['backlog', 'done'],
            'shaping → done' => ['shaping', 'done'],
            'archived → done' => ['archived', 'done'],
            // Leaving done for an active state needs the reopen flag (tested separately).
            'done → shaping' => ['done', 'shaping'],
            'done → in_sprint' => ['done', 'in_sprint'],
            'done → backlog (no reopen)' => ['done', 'backlog'],
            // Archived only restores to backlog; nothing else.
            'archived → shaping' => ['archived', 'shaping'],
            'archived → in_sprint' => ['archived', 'in_sprint'],
            // Backlog does not reach shaping's peers directly it lacks... sanity guards:
            'backlog → (unknown value)' => ['backlog', 'nonsense'],
            // A wholly unknown source status has no outgoing edges.
            'unknown → backlog' => ['nonsense', 'backlog'],
        ];
    }

    #[DataProvider('illegalTransitions')]
    public function test_illegal_transitions_are_refused(string $from, string $to): void
    {
        $this->assertFalse(
            UserStoryStatus::canTransition($from, $to),
            "expected {$from} → {$to} to be refused",
        );
    }

    public function test_reopen_flag_unlocks_done_to_backlog(): void
    {
        // Without the flag, done → backlog is refused...
        $this->assertFalse(UserStoryStatus::canTransition('done', 'backlog'));

        // ...with it, the single reopen path opens.
        $this->assertTrue(UserStoryStatus::canTransition('done', 'backlog', reopen: true));
    }

    public function test_reopen_flag_only_unlocks_backlog_never_other_active_states(): void
    {
        // Reopen is a narrow escape hatch: done → backlog only, not a general
        // "leave done" pass.
        $this->assertFalse(UserStoryStatus::canTransition('done', 'shaping', reopen: true));
        $this->assertFalse(UserStoryStatus::canTransition('done', 'in_sprint', reopen: true));
    }

    public function test_reopen_flag_does_nothing_for_a_non_done_source(): void
    {
        // The reopen branch is guarded on from === done; it must not loosen any
        // other status's rules.
        $this->assertFalse(UserStoryStatus::canTransition('archived', 'done', reopen: true));
        $this->assertFalse(UserStoryStatus::canTransition('backlog', 'done', reopen: true));
    }
}
