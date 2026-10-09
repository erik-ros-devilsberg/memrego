<?php

namespace App\Models;

/**
 * Status values for a Sprint.
 *
 * Unlike a state machine, there are no transition rules — a sprint can move to
 * any of these at any time so a mistake is trivial to correct. The only
 * constraint is that the value must be one of this set (enforced via `Rule::in`
 * on writes), and that `approved` and `done` are only reached through their
 * human-only endpoints (see assignable()).
 */
final class SprintStatus
{
    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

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
        return [self::PROPOSED, self::APPROVED, self::IN_PROGRESS, self::REVIEW, self::DONE, self::CANCELLED];
    }

    /**
     * Statuses a plain sprint write (create or update, human or agent) may set.
     * Everything except `approved` and `done`: approving and closing are human
     * acts with their own endpoints, which record who and when.
     *
     * @return list<string>
     */
    public static function assignable(): array
    {
        return array_values(array_diff(self::all(), [self::APPROVED, self::DONE]));
    }

    /**
     * Sprints whose timebox has started: approved and not yet closed. Their goal
     * and dates are fixed; to change them, cancel the sprint.
     *
     * @return list<string>
     */
    public static function started(): array
    {
        return [self::APPROVED, self::IN_PROGRESS, self::REVIEW];
    }

    /**
     * Sprints that still take stories: not done and not cancelled.
     *
     * @return list<string>
     */
    public static function open(): array
    {
        return [self::PROPOSED, self::APPROVED, self::IN_PROGRESS, self::REVIEW];
    }
}
