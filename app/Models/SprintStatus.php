<?php

namespace App\Models;

/**
 * Status values for a Sprint.
 *
 * Unlike a state machine, there are no transition rules — a mistake is trivial
 * to correct. The constraints: the value must be one of this set (enforced via
 * `Rule::in` on writes), `done` is only reached through the human-only close
 * endpoint (see assignable()), and only the human-only approve endpoint starts
 * a sprint: no plain write moves one into a started status (see started()).
 * There is no `approved` status: approving a plan starts the sprint.
 */
final class SprintStatus
{
    public const PROPOSED = 'proposed';

    public const IN_PROGRESS = 'in_progress';

    /** The work is finished and waits for the product owner to close the sprint. */
    public const REVIEW = 'review';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PROPOSED, self::IN_PROGRESS, self::REVIEW, self::DONE, self::CANCELLED];
    }

    /**
     * Statuses a plain sprint write (create or update, human or agent) may set.
     * Everything except `done`: closing is a human act with its own endpoint,
     * which records who and when. A started status is only reachable from
     * another started one (the write requests check that).
     *
     * @return list<string>
     */
    public static function assignable(): array
    {
        return array_values(array_diff(self::all(), [self::DONE]));
    }

    /**
     * Sprints whose timebox has started: approved and not yet closed. Their goal
     * and dates are fixed; to change them, cancel the sprint.
     *
     * @return list<string>
     */
    public static function started(): array
    {
        return [self::IN_PROGRESS, self::REVIEW];
    }

    /**
     * Sprints that still take stories: not done and not cancelled.
     *
     * @return list<string>
     */
    public static function open(): array
    {
        return [self::PROPOSED, self::IN_PROGRESS, self::REVIEW];
    }
}
