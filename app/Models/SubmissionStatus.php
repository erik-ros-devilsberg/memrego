<?php

namespace App\Models;

/**
 * Status of an intake submission: does it still need attention?
 *
 * `new` needs a decision and `declined` means we are not doing it; both are set
 * by the product owner (decline / reopen) while no story is attached. The other
 * two follow the attached story and are never set by hand: `promoted` while the
 * story is open, `done` once it is done (Submission::followStories).
 */
final class SubmissionStatus
{
    public const NEW = 'new';

    public const PROMOTED = 'promoted';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::NEW, self::PROMOTED, self::DONE, self::DECLINED];
    }
}
