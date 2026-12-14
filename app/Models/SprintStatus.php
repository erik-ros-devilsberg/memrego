<?php

namespace App\Models;

/**
 * A sprint's status, with the moves allowed between them (transitionsTo()).
 * There is no `approved` status: approving a plan starts the sprint. Starting
 * (approve) and `done` (close) each have their own human-only action; the map
 * says which moves exist at all, the actions in App\Actions\Sprints enforce it
 * and the policies say who may make them. A running sprint may be signed off
 * without passing through review.
 */
enum SprintStatus: string
{
    case PROPOSED = 'proposed';

    case IN_PROGRESS = 'in_progress';

    /** The work is finished and waits for the product owner to close the sprint. */
    case REVIEW = 'review';

    case DONE = 'done';

    case CANCELLED = 'cancelled';

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }

    /**
     * The statuses this one may move to.
     *
     * @return list<self>
     */
    public function transitionsTo(): array
    {
        return match ($this) {
            self::PROPOSED => [self::IN_PROGRESS, self::CANCELLED],
            // Proposed again only by taking back the approval (UnapproveSprint).
            self::IN_PROGRESS => [self::PROPOSED, self::REVIEW, self::DONE, self::CANCELLED],
            self::REVIEW => [self::IN_PROGRESS, self::DONE, self::CANCELLED],
            self::DONE => [],
            // Uncancelling: proposed again, to be approved again.
            self::CANCELLED => [self::PROPOSED],
        };
    }

    /** Whether this status may move to `$to`; staying put is always allowed. */
    public function canMoveTo(self $to): bool
    {
        return $to === $this || in_array($to, $this->transitionsTo(), true);
    }

    /**
     * Statuses a plain sprint write (create or update, human or agent) may set.
     * Everything except `done`: closing is a human act with its own endpoint,
     * which records who and when.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status !== self::DONE));
    }

    /**
     * Sprints whose timebox has started: approved and not yet closed. Their goal
     * and dates are fixed; to change them, cancel the sprint.
     *
     * @return list<self>
     */
    public static function started(): array
    {
        return [self::IN_PROGRESS, self::REVIEW];
    }

    public function isStarted(): bool
    {
        return in_array($this, self::started(), true);
    }

    /**
     * Sprints that still take stories: not done and not cancelled.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::PROPOSED, self::IN_PROGRESS, self::REVIEW];
    }

    /**
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function values(array $statuses): array
    {
        return array_map(fn (self $status) => $status->value, $statuses);
    }
}
