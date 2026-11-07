<?php

namespace Tests\Unit;

use App\Support\LicenseCode;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A license code carries its expiry date and a hash over that date. It helps
 * people be honest; it is not protection.
 */
class LicenseCodeTest extends TestCase
{
    public function test_a_code_reads_back_its_expiry_date(): void
    {
        $code = LicenseCode::make(CarbonImmutable::parse('2027-11-07'));

        $this->assertMatchesRegularExpression('/^DBADB-20271107-[0-9A-F]{16}$/', $code);
        $this->assertSame('2027-11-07', LicenseCode::expiry($code)?->toDateString());
    }

    public function test_a_code_is_read_in_any_case_and_with_spaces_around_it(): void
    {
        $code = LicenseCode::make(CarbonImmutable::parse('2027-11-07'));

        $this->assertSame('2027-11-07', LicenseCode::expiry('  '.strtolower($code)."\n")?->toDateString());
    }

    public function test_a_changed_date_no_longer_matches_its_hash(): void
    {
        $code = LicenseCode::make(CarbonImmutable::parse('2027-11-07'));

        $this->assertNull(LicenseCode::expiry(str_replace('20271107', '20991107', $code)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notCodes(): array
    {
        return [
            'empty' => [''],
            'no hash' => ['DBADB-20271107'],
            'made-up hash' => ['DBADB-20271107-0123456789ABCDEF'],
            'no such date' => ['DBADB-20270231-0123456789ABCDEF'],
            'other prefix' => ['MIT-20271107-0123456789ABCDEF'],
        ];
    }

    #[DataProvider('notCodes')]
    public function test_anything_else_is_not_a_code(string $code): void
    {
        $this->assertNull(LicenseCode::expiry($code));
    }

    public function test_an_impossible_date_with_its_own_hash_is_still_not_a_code(): void
    {
        $hash = substr(LicenseCode::make(CarbonImmutable::parse('2027-11-07')), -16);

        $this->assertNull(LicenseCode::expiry('DBADB-20270231-'.$hash));
    }
}
