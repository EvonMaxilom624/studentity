<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Registration\RegistrationPayloadCipher;

final class SyntheticMfaCrypto
{
    public function cipher(): RegistrationPayloadCipher
    {
        $encoded = config('synthetic_m1.mfa_key');
        $raw = is_string($encoded) && str_starts_with($encoded, 'base64:') ? base64_decode(substr($encoded, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new SecurityStateUnavailable('Dedicated synthetic MFA key required.');
        }

        return new RegistrationPayloadCipher('synthetic-mfa-v1', ['synthetic-mfa-v1' => hash_hmac('sha256', 'synthetic.mfa.encryption.v1', $raw, true)]);
    }

    public function __debugInfo(): array
    {
        return ['mfaKeys' => 'redacted'];
    }
}
