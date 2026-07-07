<?php

namespace App\Models;

/**
 * Status values for a Sprint.
 *
 * Unlike a state machine, there are no transition rules — a sprint can move to
 * any of these at any time so a mistake is trivial to correct. The only
 * constraint is that the value must be one of this set (enforced via `Rule::in`
 * on writes).
 */
final class SprintStatus
{
    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const IN_PROGRESS = 'in_progress';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PROPOSED, self::APPROVED, self::IN_PROGRESS, self::DONE, self::CANCELLED];
    }

    /**
     * Statuses an agent token may set on a sprint. Everything except `approved`
     * — approval is a human-only act at the dashboard, never reachable via a
     * token — so the agent write requests validate against this narrower set.
     *
     * @return list<string>
     */
    public static function agentAssignable(): array
    {
        return array_values(array_diff(self::all(), [self::APPROVED]));
    }
}
