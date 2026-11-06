<?php

namespace App\Models;

/**
 * Status values for a UserStory and the rules governing transitions between them.
 *
 * Transitions are deliberately constrained so a story cannot silently regress
 * out of `done` — reopening requires an explicit `reopen` flag (see story 09).
 */
final class UserStoryStatus
{
    public const BACKLOG = 'backlog';

    public const SHAPING = 'shaping';

    /**
     * Ready for implementation: the product owner's word that agents may plan it.
     */
    public const READY = 'ready';

    public const IN_SPRINT = 'in_sprint';

    public const DONE = 'done';

    public const ARCHIVED = 'archived';

    /**
     * Not a stored status: the `?status=active` filter, meaning still being
     * planned or worked on.
     */
    public const ACTIVE = 'active';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::BACKLOG, self::SHAPING, self::READY, self::IN_SPRINT, self::DONE, self::ARCHIVED];
    }

    /**
     * The statuses the `active` filter covers: everything not done or archived.
     *
     * @return list<string>
     */
    public static function active(): array
    {
        return [self::BACKLOG, self::SHAPING, self::READY, self::IN_SPRINT];
    }

    /**
     * Statuses a plain create or update may set. `done` is the product owner's
     * acceptance and is only reached through the human-only accept action.
     *
     * @return list<string>
     */
    public static function assignable(): array
    {
        return array_values(array_diff(self::all(), [self::DONE]));
    }

    /**
     * Allowed forward transitions, keyed by current status.
     *
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        self::BACKLOG => [self::SHAPING, self::READY, self::IN_SPRINT, self::ARCHIVED],
        self::SHAPING => [self::BACKLOG, self::READY, self::IN_SPRINT, self::ARCHIVED],
        self::READY => [self::BACKLOG, self::SHAPING, self::IN_SPRINT, self::ARCHIVED],
        self::IN_SPRINT => [self::SHAPING, self::DONE, self::BACKLOG, self::ARCHIVED],
        self::DONE => [self::ARCHIVED], // out of `done` to an active state needs reopen
        self::ARCHIVED => [self::BACKLOG], // restore
    ];

    /**
     * Whether `$from` may transition to `$to`. A no-op (same status) is allowed.
     * Reopening from `done` to `backlog` is allowed only when `$reopen` is true.
     */
    public static function canTransition(string $from, string $to, bool $reopen = false): bool
    {
        if ($from === $to) {
            return true;
        }

        if ($from === self::DONE && $reopen && $to === self::BACKLOG) {
            return true;
        }

        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }
}
