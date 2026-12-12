<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticIdentitySchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic namespace required.');
        }
        $s = ['bsonType' => 'string'];
        $n = ['bsonType' => 'long'];
        $b = ['bsonType' => 'bool'];
        $a = ['bsonType' => 'array', 'items' => $s];
        $d = ['bsonType' => 'date'];
        $shapes = [
            'identity_subjects_v1' => ['_id' => $s, 'system_id' => $s, 'program_id' => $s, 'canonical_id' => $s, 'revision' => $n, 'verified' => $b, 'blocked' => $b, 'status' => $s, 'university_id' => $s, 'last_command' => $s, 'last_result' => $s],
            'identity_claims_v1' => ['_id' => $s, 'university_id' => $s, 'canonical_id' => $s, 'case_id' => $s],
            'identity_cases_v1' => ['_id' => $s, 'members' => $a, 'status' => $s, 'revision' => $n, 'data_hash' => $s, 'claim_id' => $s],
            'identity_evidence_v1' => ['_id' => $s, 'student_id' => $s, 'program_id' => $s, 'university_id' => $s, 'person_key' => $s, 'kind' => $s, 'source_id' => $s, 'authorized' => $b, 'revision' => $n, 'expires_at' => $d, 'year_level' => ['bsonType' => 'int'], 'classification' => $s, 'canonical_student_id' => $s],
            'identity_previews_v1' => ['_id' => $s, 'case_id' => $s, 'actor_id' => $s, 'session_digest' => $s, 'command_hash' => $s, 'snapshot_hash' => $s, 'version' => $n, 'expires_at' => $d, 'used' => $b],
            'identity_decisions_v1' => ['_id' => $s, 'student_id' => $s, 'data_hash' => $s],
        ];
        $authority = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        foreach ($shapes as $name => $properties) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'required' => array_keys($properties), 'properties' => $properties + ['usage_revision' => $n], 'additionalProperties' => false]];
            $info = iterator_to_array($authority->listCollections(['filter' => ['name' => $name]]));
            if (! $info && $initialize) {
                $authority->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $info = iterator_to_array($authority->listCollections(['filter' => ['name' => $name]]));
            }
            $options = $info ? json_decode(json_encode($info[0]->getOptions()), true) : [];
            if (! $info || $info[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction']) || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Identity schema mismatch; no automatic repair.');
            }
        }
    }
}
