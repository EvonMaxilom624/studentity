<?php

declare(strict_types=1);

namespace App\Domain\Authentication;

/** RFC 6238 SHA1; explicit digit count permits published test vectors. */
final class Totp
{
    public static function code(#[\SensitiveParameter] string $secret, int $step, int $digits = 6): string
    {
        if (strlen($secret) < 20 || $step < 0 || ! in_array($digits, [6, 8], true)) {
            throw new \InvalidArgumentException('Invalid TOTP envelope.');
        }
        $hash = hash_hmac('sha1', pack('N2', intdiv($step, 4294967296), $step % 4294967296), $secret, true);
        $offset = ord($hash[19]) & 15;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function match(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, int $at): ?int
    {
        if (! preg_match('/\A[0-9]{6}\z/D', $code) || $at < 30) {
            return null;
        }
        $found = null;
        for ($step = intdiv($at, 30) - 1; $step <= intdiv($at, 30) + 1; $step++) {
            if (hash_equals(self::code($secret, $step), $code)) {
                $found = $step;
            }
        }

        return $found;
    }

    public static function base32(#[\SensitiveParameter] string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($secret) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $result = '';
        foreach (str_split($bits, 5) as $part) {
            $result .= $alphabet[bindec(str_pad($part, 5, '0'))];
        }

        return $result;
    }
}
