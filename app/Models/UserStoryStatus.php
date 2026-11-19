<?php

namespace App\Models;

/**
 * A user story's status, with the moves allowed between them (transitionsTo()).
 * A story cannot silently regress out of `done`: reopening needs an explicit
 * `reopen` flag. `done` itself is the product owner's acceptance, reached only
 * through the accept action.
 */
enum UserStoryStatus: string
{
    case BACKLOG = 'backlog';

    case SHAPING = 'shaping';

    /** Ready for implementation: the product owner's word that agents may plan it. */
    case READY = 'ready';

    case IN_SPRINT = 'in_sprint';

    case DONE = 'done';

    case ARCHIVED = 'archived';

    /**
     * Not a stored status: the `?status=active` filter, meaning still being
     * planned or worked on.
     */
    public const ACTIVE = 'active';

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }

    /**
     * The statuses the `active` filter covers: everything not done or archived.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::BACKLOG, self::SHAPING, self::READY, self::IN_SPRINT];
    }

    /**
     * Statuses a plain create or update may set: all but `done`.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status !== self::DONE));
    }

    /**
     * The statuses this one may move to (reopening from `done` aside).
     *
     * @return list<self>
     */
    public function transitionsTo(): array
    {
        return match ($this) {
            self::BACKLOG => [self::SHAPING, self::READY, self::IN_SPRINT, self::ARCHIVED],
            self::SHAPING => [self::BACKLOG, self::READY, self::IN_SPRINT, self::ARCHIVED],
            self::READY => [self::BACKLOG, self::SHAPING, self::IN_SPRINT, self::ARCHIVED],
            self::IN_SPRINT => [self::SHAPING, self::DONE, self::BACKLOG, self::ARCHIVED],
            self::DONE => [self::ARCHIVED],
            self::ARCHIVED => [self::BACKLOG],
        };
    }

    /**
     * Whether this status may move to `$to`. Staying put is always allowed;
     * `done` back to `backlog` only with `$reopen`.
     */
    public function canMoveTo(self $to, bool $reopen = false): bool
    {
        if ($to === $this) {
            return true;
        }

        if ($this === self::DONE && $reopen && $to === self::BACKLOG) {
            return true;
        }

        return in_array($to, $this->transitionsTo(), true);
    }
}
