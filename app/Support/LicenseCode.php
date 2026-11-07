<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * A DBADB license code: `DBADB-YYYYMMDD-<hash>`, valid through that date. The
 * hash is an HMAC over the date with a key in the source, so the check helps
 * people be honest and is not protection: anyone may read the key, and that is
 * accepted.
 */
final class LicenseCode
{
    private const KEY = 'memrego-dbadb-dont-be-a-d-bag';

    public static function make(CarbonImmutable $expires): string
    {
        $date = $expires->format('Ymd');

        return "DBADB-{$date}-".self::hash($date);
    }

    /**
     * The date a code is valid through, or null when it is not a code.
     */
    public static function expiry(string $code): ?CarbonImmutable
    {
        if (! preg_match('/^DBADB-(\d{4})(\d{2})(\d{2})-([0-9A-F]{16})$/', strtoupper(trim($code)), $m)) {
            return null;
        }
        [, $year, $month, $day, $hash] = $m;
        if (! checkdate((int) $month, (int) $day, (int) $year) || ! hash_equals(self::hash($year.$month.$day), $hash)) {
            return null;
        }

        return CarbonImmutable::create((int) $year, (int) $month, (int) $day);
    }

    private static function hash(string $date): string
    {
        return strtoupper(substr(hash_hmac('sha256', $date, self::KEY), 0, 16));
    }
}
