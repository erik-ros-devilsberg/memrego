<?php

namespace Tests\Unit;

use App\Support\LicenseCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\SignsLicenses;

/**
 * A licence code is the website's signature over the installation code and the
 * licence date: it holds for both together or not at all.
 */
class LicenseCodeTest extends TestCase
{
    use SignsLicenses;

    /** The worked example in docs/system.md; the website is tested against it too. */
    private const EXAMPLE = 'BCCQUG7POFKPWLKTNP7P3B3PRLV57TN377C6LBPCKVEB4XT5CVNM3U6JPTXBQMXL55W64UNLDJSRY4GVPEBNGKPOYADFBSDFJDKUAAA';

    private function valid(string $code, string $installation = 'KRTBNW', string $date = '2026-12-16', string $key = self::TEST_PUBLIC_KEY): bool
    {
        return LicenseCode::valid($code, $installation, $date, $key);
    }

    public function test_the_worked_example_is_valid(): void
    {
        $this->assertSame(self::EXAMPLE, $this->signLicense('KRTBNW', '2026-12-16'));
        $this->assertTrue($this->valid(self::EXAMPLE));
    }

    public function test_a_code_typed_in_groups_and_in_lower_case_is_valid(): void
    {
        $typed = strtolower(chunk_split(self::EXAMPLE, 5, ' '));

        $this->assertTrue($this->valid($typed));
        $this->assertTrue($this->valid(chunk_split(self::EXAMPLE, 5, '-')));
        $this->assertSame(self::EXAMPLE, LicenseCode::normalise($typed));
    }

    public function test_it_holds_only_for_its_own_installation_and_date(): void
    {
        $this->assertFalse($this->valid(self::EXAMPLE, installation: 'KRTBNX'));
        $this->assertFalse($this->valid(self::EXAMPLE, date: '2026-12-17'));
    }

    public function test_it_holds_only_for_the_key_that_signed_it(): void
    {
        $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        $this->assertFalse($this->valid(self::EXAMPLE, key: $other));
    }

    public function test_without_a_usable_public_key_nothing_is_valid(): void
    {
        $this->assertFalse($this->valid(self::EXAMPLE, key: ''));
        $this->assertFalse($this->valid(self::EXAMPLE, key: 'not a key'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notCodes(): array
    {
        return [
            'empty' => [''],
            'one character changed' => ['C'.substr(self::EXAMPLE, 1)],
            'cut short' => [substr(self::EXAMPLE, 0, -1)],
            'too long' => [self::EXAMPLE.'A'],
            'not base32' => [str_repeat('1', 103)],
            'the old format' => ['DBADB-20271107-0123456789ABCDEF'],
        ];
    }

    #[DataProvider('notCodes')]
    public function test_anything_else_is_not_a_code(string $code): void
    {
        $this->assertFalse($this->valid($code));
    }
}
