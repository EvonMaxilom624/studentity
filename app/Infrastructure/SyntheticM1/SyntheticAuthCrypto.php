<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Registration\RegistrationPayloadCipher;

final class SyntheticAuthCrypto
{
    private function key(string $domain): string
    {
        $encoded = config('synthetic_m1.authentication_key');
        $key = is_string($encoded) && str_starts_with($encoded, 'base64:') ? base64_decode(substr($encoded, 7), true) : false;
        if ($key === false || strlen($key) !== 32) {
            throw new SecurityStateUnavailable('Dedicated synthetic authentication key required.');
        }

        return hash_hmac('sha256', 'synthetic.auth.v1:'.$domain, $key, true);
    }

    public function cipher(): RegistrationPayloadCipher
    {
        return new RegistrationPayloadCipher('synthetic-auth-v1', ['synthetic-auth-v1' => $this->key('encryption')]);
    }

    public function digest(string $id, string $purpose, string $payloadHash, #[\SensitiveParameter] string $secret): string
    {
        return hash_hmac('sha256', json_encode([$id, $purpose, $payloadHash, $secret], JSON_THROW_ON_ERROR), $this->key('proof'), true);
    }

    public function recipient(string $email): string
    {
        return hash_hmac('sha256', $email, $this->key('cooldown'));
    }

    public function __debugInfo(): array
    {
        return ['authenticationKeys' => 'redacted'];
    }
}
