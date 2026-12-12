<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticPrivilegedRecoverySchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic privileged namespace required.');
        }
        $s = ['bsonType' => 'string'];
        $n = ['bsonType' => 'long'];
        $i = ['bsonType' => 'int'];
        $d = ['bsonType' => 'date'];
        $b = ['bsonType' => 'bool'];
        $shapes = [
            'privileged_intakes_v1' => ['_id' => $s, 'target_id' => $s, 'person_key' => $s, 'evidence_refs' => ['bsonType' => 'array', 'minItems' => 3, 'maxItems' => 3, 'items' => $s], 'authorized' => $b, 'expires_at' => $d, 'revision' => $n, 'epoch' => $n, 'authorization' => $s, 'credential_fingerprint' => $s, 'email_fingerprint' => $s, 'mfa_fingerprint' => $s, 'recipient' => $s, 'owner_digest' => $s],
            'privileged_evidence_v1' => ['_id' => $s, 'target_id' => $s, 'kind' => $s, 'person_key' => $s, 'source_id' => $s, 'authorized' => $b, 'revision' => $n, 'expires_at' => $d],
            'custodian_appointments_v1' => ['_id' => $s, 'principal_id' => $s, 'designation_id' => $s, 'authorized' => $b, 'expires_at' => $d, 'revision' => $n],
            'custodian_assertions_v1' => ['_id' => $s, 'case_id' => $s, 'appointment_ref' => $s, 'decision' => ['enum' => ['approve', 'deny']], 'evidence_ref' => $s, 'source_hash' => $s, 'proof_digest' => $s, 'mfa_at' => $d, 'expires_at' => $d, 'used' => $b],
            'privileged_recoveries_v1' => ['_id' => $s, 'state' => ['enum' => ['open', 'approved', 'enrolled', 'rejected', 'closed']], 'source_hash' => $s, 'local_hash' => $s, 'version' => $n,
                'approvals' => ['bsonType' => 'array', 'maxItems' => 2, 'items' => ['bsonType' => 'object', 'required' => ['ref', 'principal', 'designation', 'assertion', 'appointment_hash', 'assertion_hash'], 'properties' => array_fill_keys(['ref', 'principal', 'designation', 'assertion', 'appointment_hash', 'assertion_hash'], $s), 'additionalProperties' => false]],
                'attempts' => ['bsonType' => 'int', 'minimum' => 0, 'maximum' => 5], 'draft' => ['bsonType' => 'binData'], 'credential_id' => $s, 'generation' => $i],
        ];
        $db = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        foreach ($shapes as $name => $properties) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'required' => array_keys($properties), 'properties' => $properties + ['usage_revision' => $n, 'attempts' => ['bsonType' => 'int', 'minimum' => 0, 'maximum' => 5]], 'additionalProperties' => false]];
            $info = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            if (! $info && $initialize) {
                $db->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $info = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            }
            $options = $info ? json_decode(json_encode($info[0]->getOptions()), true) : [];
            if (! $info || $info[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction']) || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Privileged schema mismatch; no repair.');
            }
        }
    }
}
