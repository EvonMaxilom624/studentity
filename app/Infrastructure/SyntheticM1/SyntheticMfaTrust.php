<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Session;

final class SyntheticMfaTrust
{
    public static function valid(Database $security, string $userId, mixed $local, mixed $anchor, ?Session $session = null): bool
    {
        $options = $session ? ['session' => $session] : [];
        if (! ($local['mfa_verified_at'] ?? null) instanceof UTCDateTime || ! ($anchor['mfa_verified_at'] ?? null) instanceof UTCDateTime
            || (string) $local['mfa_verified_at'] !== (string) $anchor['mfa_verified_at']
            || ! is_string($local['mfa_credential_id'] ?? null) || $local['mfa_credential_id'] !== ($anchor['mfa_credential_id'] ?? null)
            || ($local['mfa_generation'] ?? null) !== ($anchor['mfa_generation'] ?? null)
            || ($local['mfa_step'] ?? null) !== ($anchor['mfa_step'] ?? null)) {
            return false;
        }
        $authority = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        $pin = $authority->selectCollection('mfa_credentials_v1')->findOne(['_id' => $userId], $options);
        $rows = $security->selectCollection('credentials')->find(['user_id' => $userId, 'credential_type' => 'totp', 'invalidated_at' => ['$exists' => false]], $options + ['limit' => 2])->toArray();
        if (! $pin || count($rows) !== 1 || ! ($rows[0]['encrypted_secret'] ?? null) instanceof Binary) {
            return false;
        }

        return $pin['credential_id'] === $local['mfa_credential_id'] && $rows[0]['_id'] === $pin['credential_id']
            && (int) $pin['generation'] === (int) $local['mfa_generation']
            && (int) (string) $pin['last_step'] >= (int) (string) $local['mfa_step']
            && hash_equals($pin['secret_hash'], hash('sha256', $rows[0]['encrypted_secret']->getData()));
    }
}
