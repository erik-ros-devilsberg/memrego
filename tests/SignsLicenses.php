<?php

namespace Tests;

use App\Support\LicenseCode;

/**
 * Plays the Memrego website: signs licences with the test key from the worked
 * example in docs/system.md. No real installation accepts this key.
 */
trait SignsLicenses
{
    private const TEST_KEY_SEED = 'QcmjJagpXAWrS2+Dt/qY1o7p9hmTZJh9EPNq7lXRGi0=';

    protected const TEST_PUBLIC_KEY = 'Te00nq0bmWpTELLaXZ9XCtAOE+t9iYdnRJEseYTzpVg=';

    protected function signLicense(string $installationCode, string $date): string
    {
        $pair = sodium_crypto_sign_seed_keypair((string) base64_decode(self::TEST_KEY_SEED, true));
        $signature = sodium_crypto_sign_detached(
            LicenseCode::signedText($installationCode, $date),
            sodium_crypto_sign_secretkey($pair),
        );

        $bits = '';
        foreach (str_split($signature) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }

        return implode('', array_map(
            fn (string $five): string => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[(int) bindec(str_pad($five, 5, '0'))],
            str_split($bits, 5),
        ));
    }
}
