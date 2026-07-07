<?php

namespace App\Models;

/**
 * Lifecycle status of an intake submission.
 *
 * The human dashboard is capture-only: it always files a submission as `new`
 * and never changes it. Triage — promoting a submission toward the backlog or
 * declining it — is an agent-surface power (story 22), so those states live
 * here and are reachable only through the agent submissions endpoint.
 */
final class SubmissionStatus
{
    public const NEW = 'new';

    public const PROMOTED = 'promoted';

    public const DECLINED = 'declined';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::NEW, self::PROMOTED, self::DECLINED];
    }
}
