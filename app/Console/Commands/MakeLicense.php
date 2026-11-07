<?php

namespace App\Console\Commands;

use App\Support\LicenseCode;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * A license code for someone who paid offline or got a waiver.
 */
class MakeLicense extends Command
{
    protected $signature = 'license:make {expires? : Valid through this date (YYYY-MM-DD); a year from today by default}';

    protected $description = 'Print a DBADB license code valid through the given date.';

    public function handle(): int
    {
        $expires = $this->argument('expires');
        if ($expires === null) {
            $this->line(LicenseCode::make(today()->toImmutable()->addYear()));

            return self::SUCCESS;
        }

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $expires, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->error('The expiry date is a date: YYYY-MM-DD.');

            return self::FAILURE;
        }

        $this->line(LicenseCode::make(CarbonImmutable::parse((string) $expires)->startOfDay()));

        return self::SUCCESS;
    }
}
