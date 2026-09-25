<?php

namespace App\Models;

/**
 * Status values for a SprintTask. `in_progress` tells everyone — including the
 * assignee's other agents — that someone is working on the task; only an
 * assigned task can be in progress, and a change of assignee resets to `open`.
 * Otherwise a task may move between the states freely.
 */
final class SprintTaskStatus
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
