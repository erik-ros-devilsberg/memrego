<?php

namespace App\Models;

/**
 * The kind of intake submission. A submission is either a feature request or a
 * bug report — no other types for now.
 */
final class SubmissionType
{
    public const FEATURE = 'feature';

    public const BUG = 'bug';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::FEATURE, self::BUG];
    }
}
