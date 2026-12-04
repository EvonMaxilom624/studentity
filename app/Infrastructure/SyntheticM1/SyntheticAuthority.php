<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AuthorityEvidence;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\SecurityStateAuthority;
use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Operation\FindOneAndUpdate;

/** Independent database only SIMULATES a separate recovery domain; never production authority. */
final class SyntheticAuthority implements SecurityStateAuthority
{
    public function __construct(private Database $database) {}

    public function trust(AuthorizationContext $context): void
    {
        // First synthetic login pins the fixture account. Later logins must not
        // silently bless restored grants/epochs. Explicit checkpoint changes are
        // part of the subsequent authorized role/recovery workflows.
        $checkpoint = $this->database->selectCollection('accounts')->findOneAndUpdate(
            ['_id' => $context->userId],
            ['$setOnInsert' => ['epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest()]],
            ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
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

        return $row === null || $checkpoint === null ? null : new AuthorityEvidence($userId, $sessionDigest, (int) $checkpoint['epoch'], $checkpoint['authorization'], $row['expires']->toDateTime()->getTimestamp(), revoked: $row['revoked'] || (int) $row['epoch'] !== (int) $checkpoint['epoch'] || ! hash_equals($row['authorization'], $checkpoint['authorization']));
    }

    public function revoke(string $userId, string $sessionDigest): void
    {
        $result = $this->database->selectCollection('sessions')->updateOne(['_id' => $sessionDigest, 'user' => $userId], ['$set' => ['revoked' => true]]);
        if ($result->getMatchedCount() !== 1) {
            throw new \RuntimeException('Synthetic authority unavailable.');
        }
    }
}
