<?php

namespace App\Models;

/**
 * Status values for a WorkPackage. `in_progress` tells everyone — including the
 * assignee's other agents — that someone is working on the work package; only an
 * assigned work package can be in progress, and a change of assignee resets to `open`.
 * Otherwise a work package may move between the states freely.
 */
final class WorkPackageStatus
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const DONE = 'done';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::OPEN, self::IN_PROGRESS, self::DONE];
    }
}
