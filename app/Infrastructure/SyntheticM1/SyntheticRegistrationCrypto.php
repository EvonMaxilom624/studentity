<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\ChallengeVerifier;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Registration\RegistrationPayloadCipher;

final class SyntheticRegistrationCrypto
{
    private function key(): string
    {
        $encoded = config('synthetic_m1.registration_key');
        $raw = is_string($encoded) && str_starts_with($encoded, 'base64:') ? base64_decode(substr($encoded, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new SecurityStateUnavailable('Dedicated synthetic registration key required.');
        }

        return $raw;
    }

    public function cipher(): RegistrationPayloadCipher
    {
        return new RegistrationPayloadCipher('synthetic-registration-v1', ['synthetic-registration-v1' => $this->key()]);
    }

    public function verifier(): ChallengeVerifier
    {
        return new ChallengeVerifier(hash_hmac('sha256', 'synthetic.registration.challenge-key.v1', $this->key(), true));
    }

    public function __debugInfo(): array
    {
        return ['registrationKeys' => 'redacted'];
    }
}
