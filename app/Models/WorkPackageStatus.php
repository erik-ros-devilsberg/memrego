<?php

namespace App\Models;

/**
 * A work package's status. `in_progress` tells everyone, including the
 * assignee's other agents, that someone is working on it; only an assigned work
 * package can be in progress, and a change of assignee resets it to `open`.
 * Otherwise a work package moves freely between the statuses.
 */
enum WorkPackageStatus: string
{
    case OPEN = 'open';

    case IN_PROGRESS = 'in_progress';

    case DONE = 'done';

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }

    /**
     * The statuses this one may move to: any other.
     *
     * @return list<self>
     */
    public function transitionsTo(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status !== $this));
    }

    public function canMoveTo(self $to): bool
    {
        return $to === $this || in_array($to, $this->transitionsTo(), true);
    }
}
