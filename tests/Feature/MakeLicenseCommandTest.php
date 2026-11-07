<?php

namespace Tests\Feature;

use App\Support\LicenseCode;
use Tests\TestCase;

/**
 * `license:make` prints a code for a paid-offline license or a waiver: valid
 * through the given date, a year from today by default.
 */
class MakeLicenseCommandTest extends TestCase
{
    public function test_it_prints_a_code_valid_through_the_given_date(): void
    {
        $this->artisan('license:make', ['expires' => '2027-03-01'])
            ->expectsOutput(LicenseCode::make(today()->toImmutable()->setDate(2027, 3, 1)))
            ->assertSuccessful();
    }

    public function test_without_a_date_the_code_runs_a_year(): void
    {
        $this->travelTo('2026-11-07 10:00');

        $this->artisan('license:make')
            ->expectsOutput(LicenseCode::make(today()->toImmutable()->addYear()))
            ->assertSuccessful();
    }

    public function test_a_date_that_is_not_a_date_is_refused(): void
    {
        $this->artisan('license:make', ['expires' => 'next week'])
            ->expectsOutput('The expiry date is a date: YYYY-MM-DD.')
            ->assertFailed();
    }
}
