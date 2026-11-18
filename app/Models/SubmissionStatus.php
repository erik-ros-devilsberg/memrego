<?php

namespace App\Models;

/**
 * Status of an intake submission: does it still need attention?
 *
 * `new` needs a decision and `declined` means we are not doing it. With a story
 * attached the status follows the story: `promoted` while the story is open,
 * `done` once it is done (Submission::followStories). The product owner may set
 * any of new, declined and done by hand (reopen, decline, done), with or without
 * a story; an attached story stays, and its next status change sets the status
 * again.
 */
final class SubmissionStatus
{
    public const NEW = 'new';

    public const PROMOTED = 'promoted';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    /**
     * Not a stored status: the `?status=active` filter, meaning still open
     * (needs a decision, or its story is still being worked on).
     */
    public const ACTIVE = 'active';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::NEW, self::PROMOTED, self::DONE, self::DECLINED];
    }

    /**
     * The statuses the `active` filter covers: everything but done and declined.
     *
     * @return list<string>
     */
    public static function active(): array
    {
        return [self::NEW, self::PROMOTED];
    }
}
