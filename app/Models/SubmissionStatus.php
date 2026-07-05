<?php

namespace App\Models;

/**
 * Lifecycle status of an intake submission.
 *
 * Capture-only for now: a submission is always `new`. Triage (promote/decline)
 * is a deliberately separate, later story — when it lands it will add the
 * `promoted`/`declined` states here rather than changing any current behaviour.
 */
final class SubmissionStatus
{
    public const NEW = 'new';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::NEW];
    }
}
