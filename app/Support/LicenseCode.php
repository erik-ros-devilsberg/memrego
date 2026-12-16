<?php

namespace App\Support;

/**
 * A DBADB licence code: the Memrego website's Ed25519 signature over the
 * installation code and the licence date, in base32. The app has only the
 * public key, so it can check a code and not make one, offline. The format and
 * a worked example are in docs/system.md; the website signs by it.
 */
final class LicenseCode
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** The base32 length of a 64-byte signature, without padding. */
    private const LENGTH = 103;

    /**
     * The text the website signs; the date is YYYY-MM-DD.
     */
    public static function signedText(string $installationCode, string $date): string
    {
        return "memrego-license:v1:{$installationCode}:{$date}";
    }

    /**
     * The code as it is stored: typed in any case, in groups with spaces or
     * dashes, it is the same code.
     */
    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    public static function valid(string $code, string $installationCode, string $date, string $publicKey): bool
    {
        $signature = self::signature(self::normalise($code));
        $key = base64_decode($publicKey, true);
        if ($signature === null || $key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($signature, self::signedText($installationCode, $date), $key);
    }

    /**
     * @return non-empty-string|null the 64 bytes, or null when it is not base32 of that length
     */
    private static function signature(string $code): ?string
    {
        if (strlen($code) !== self::LENGTH || strspn($code, self::ALPHABET) !== self::LENGTH) {
            return null;
        }
        $bits = '';
        foreach (str_split($code) as $character) {
            $bits .= sprintf('%05b', strpos(self::ALPHABET, $character));
        }
        $bytes = '';
        foreach (str_split(substr($bits, 0, SODIUM_CRYPTO_SIGN_BYTES * 8), 8) as $byte) {
            $bytes .= chr((int) bindec($byte) & 0xFF);
        }

        return $bytes;
    }
}
