<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Identifiers\SystemIdAllocation;
use App\Domain\Identifiers\SystemIdIssuer;
use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

/** Same-server synthetic issuer. Reservations survive app rollback; IDs are never reassigned. */
final class SyntheticSystemIdIssuer implements SystemIdIssuer
{
    private Database $authority;

    public function __construct(private Database $security)
    {
        SyntheticRegistrationSchema::check($security);
        $this->authority = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
    }

    public function reserve(string $operationId, string $intentFingerprint): SystemIdAllocation
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 8; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $candidate = 'STY-'.gmdate('Y').'-'.$suffix;
            // Validate the operation envelope using the existing domain value object.
            new SystemIdAllocation($operationId, $intentFingerprint, $candidate, 'reserved', 1);
            try {
                $row = $this->authority->selectCollection('system_ids_v1')->findOneAndUpdate(['_id' => $operationId], ['$setOnInsert' => [
                    'system_id' => $candidate, 'intent_fingerprint' => $intentFingerprint, 'state' => 'reserved', 'revision' => new Int64(1), 'created_at' => new UTCDateTime,
                ]], ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
                if (! hash_equals($intentFingerprint, $row['intent_fingerprint'])) {
                    throw new SecurityStateUnavailable('Original issuance command mismatch.');
                }

                return $this->allocation($row);
            } catch (BulkWriteException $error) {
                if ($error->getCode() !== 11000) {
                    throw $error;
                }
            }
        }
        throw new SecurityStateUnavailable('Synthetic issuance collision limit.');
    }

    public function lookup(string $operationId): ?SystemIdAllocation
    {
        $row = $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $operationId]);

        return $row === null ? null : $this->allocation($row);
    }

    public function issued(SystemIdAllocation $allocation, Session $session): void
    {
        $result = $this->authority->selectCollection('system_ids_v1')->updateOne(['_id' => $allocation->operationId, 'system_id' => $allocation->systemId,
            'intent_fingerprint' => $allocation->intentFingerprint, 'state' => 'reserved'], ['$set' => ['state' => 'issued', 'issued_at' => new UTCDateTime], '$inc' => ['revision' => new Int64(1)]], ['session' => $session]);
        abort_unless($result->getMatchedCount() === 1, 409);
    }

    private function allocation(mixed $row): SystemIdAllocation
    {
        return new SystemIdAllocation($row['_id'], $row['intent_fingerprint'], $row['system_id'], $row['state'], (int) (string) $row['revision']);
    }
}
