<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AuthorityEvidence;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\SecurityStateAuthority;
use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;

/** Independent database only SIMULATES a separate recovery domain; never production authority. */
final class SyntheticAuthority implements SecurityStateAuthority
{
    public function __construct(private Database $database) {}

    public function trust(AuthorizationContext $context): void
    {
        // Enrollment is explicit. Missing authority must never be recreated from application state.
        $checkpoint = $this->database->selectCollection('accounts')->findOne(['_id' => $context->userId]);
        if ($checkpoint === null) {
            throw new SecurityStateUnavailable('Synthetic checkpoint unavailable.');
        }
        if ((int) $checkpoint['epoch'] !== $context->securityEpoch || ! hash_equals($checkpoint['authorization'], $context->authorizationDigest())) {
            throw new SecurityStateUnavailable('Synthetic checkpoint mismatch.');
        }
        $this->database->selectCollection('sessions')->insertOne([
            '_id' => $context->sessionDigest, 'user' => $context->userId, 'epoch' => $context->securityEpoch,
            'authorization' => $context->authorizationDigest(), 'expires' => new UTCDateTime($context->expiresAt * 1000), 'revoked' => false,
        ]);
    }

    public function evidence(string $userId, string $sessionDigest): ?AuthorityEvidence
    {
        $row = $this->database->selectCollection('sessions')->findOne(['_id' => $sessionDigest, 'user' => $userId]);

        $checkpoint = $this->database->selectCollection('accounts')->findOne(['_id' => $userId]);

        $credentialsSafe = LocalRoleAccounts::ready(new Database($this->database->getManager(), 'studentity_synthetic_m1_security'), $userId) && $checkpoint !== null && hash_equals($checkpoint['credential_fingerprint'] ?? '', SyntheticAccountState::credentialFingerprint(new Database($this->database->getManager(), 'studentity_synthetic_m1_security'), $userId));
        $mfaInvalid = ! SyntheticAccountState::emailSafe(new Database($this->database->getManager(), 'studentity_synthetic_m1_security'), $userId);
        if ($row !== null) {
            $security = new Database($this->database->getManager(), 'studentity_synthetic_m1_security');
            $local = $security->selectCollection('user_sessions')->findOne(['user_id' => $userId, 'session_digest' => new Binary(hex2bin($sessionDigest))]);
            if (isset($local['mfa_verified_at']) || isset($row['mfa_verified_at'])) {
                $mfaInvalid = $mfaInvalid || ! SyntheticMfaTrust::valid($security, $userId, $local, $row);
            }
        }

        return $row === null || $checkpoint === null ? null : new AuthorityEvidence($userId, $sessionDigest, (int) $checkpoint['epoch'], $checkpoint['authorization'], $row['expires']->toDateTime()->getTimestamp(), revoked: $mfaInvalid || $row['revoked'] || (int) $row['epoch'] !== (int) $checkpoint['epoch'] || ! hash_equals($row['authorization'], $checkpoint['authorization']), credentialsSafe: $credentialsSafe);
    }

    public function revoke(string $userId, string $sessionDigest): void
    {
        $result = $this->database->selectCollection('sessions')->updateOne(['_id' => $sessionDigest, 'user' => $userId], ['$set' => ['revoked' => true]]);
        if ($result->getMatchedCount() !== 1) {
            throw new \RuntimeException('Synthetic authority unavailable.');
        }
    }
}
