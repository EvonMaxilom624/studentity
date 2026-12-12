<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticRecoverySchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic recovery namespace required.');
        }
        $s = ['bsonType' => 'string'];
        $d = ['bsonType' => 'date'];
        $b = ['bsonType' => 'binData'];
        $required = ['_id' => $s, 'user_id' => $s, 'state' => $s, 'local_hash' => $s, 'epoch' => ['bsonType' => 'int'], 'authorization' => $s, 'credential_fingerprint' => $s, 'email_fingerprint' => $s, 'subject_revision' => ['bsonType' => 'long'], 'refs' => ['bsonType' => 'array', 'items' => $s], 'expires_at' => $d, 'admin_id' => $s, 'admin_session' => $s];
        $shapes = [
            'lost_email_recoveries_v1' => ['required' => array_keys($required), 'properties' => $required + [
                'admin_authorization' => $s, 'email' => $s, 'code_digest' => $s, 'token_digest' => $s,
                'phase' => $s, 'attempts' => ['bsonType' => 'int', 'minimum' => 0, 'maximum' => 5],
            ]],
            'recovery_mailbox_v1' => ['required' => ['_id', 'case_id', 'ciphertext', 'created_at'], 'properties' => ['_id' => $s, 'case_id' => $s, 'ciphertext' => $b, 'created_at' => $d]],
        ];
        $db = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        foreach ($shapes as $name => $shape) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false] + $shape];
            $info = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            if (! $info && $initialize) {
                $db->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $info = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            }
            $options = $info ? json_decode(json_encode($info[0]->getOptions()), true) : [];
            if (! $info || $info[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction']) || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Recovery schema mismatch; no repair.');
            }
        }
    }
}
