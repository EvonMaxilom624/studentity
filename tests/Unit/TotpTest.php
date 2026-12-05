<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Authentication\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    public static function vectors(): array
    {
        return [[59, '94287082'], [1111111109, '07081804'], [1111111111, '14050471'], [1234567890, '89005924'], [2000000000, '69279037'], [20000000000, '65353130']];
    }

    #[DataProvider('vectors')]
    public function test_rfc6238_sha1_vectors_including_large_timestamp(int $at, string $expected): void
    {
        self::assertSame($expected, Totp::code('12345678901234567890', intdiv($at, 30), 8));
    }

    public function test_six_digit_window_is_bounded_and_rejects_malformed_input(): void
    {
        $secret = str_repeat('s', 20);
        self::assertSame(99, Totp::match($secret, Totp::code($secret, 99), 3000));
        self::assertSame(101, Totp::match($secret, Totp::code($secret, 101), 3000));
        self::assertNull(Totp::match($secret, Totp::code($secret, 98), 3000));
        self::assertNull(Totp::match($secret, Totp::code($secret, 102), 3000));
        self::assertSame(100, Totp::match($secret, Totp::code($secret, 100), 3000));
        self::assertNull(Totp::match($secret, Totp::code($secret, 97), 3000));
        self::assertNull(Totp::match($secret, 'not-a-code', 3000));
        self::assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', Totp::base32('12345678901234567890'));
    }
}
