<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticRecoveryCompletionSchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic receipt namespace required.');
        }
        $s = ['bsonType' => 'string'];
        $h = $s + ['pattern' => '^[a-f0-9]{64}$'];
        $fields = array_fill_keys(['_id', 'command_mac', 'key_id', 'case_hash', 'pin_hash', 'post_state', 'seal'], $h)
            + ['operation' => ['enum' => ['lost_email', 'privileged']], 'case_id' => $s, 'user_id' => $s,
                'sources' => ['bsonType' => 'array', 'minItems' => 1, 'maxItems' => 32, 'items' => [
                    'bsonType' => 'object', 'required' => ['collection', 'id', 'digest'], 'additionalProperties' => false,
                    'properties' => ['collection' => $s, 'id' => $s, 'digest' => $h]]],
                'created_at' => ['bsonType' => 'date'], 'proof_expires_at' => ['bsonType' => 'date'],
                'schema_version' => ['enum' => [1]]];
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false, 'required' => array_keys($fields), 'properties' => $fields]];
        $db = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        $name = 'recovery_completion_receipts_v1';
        $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
        if (! $infos && $initialize) {
            $db->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
            $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
        }
        $options = $infos ? json_decode(json_encode($infos[0]->getOptions(), JSON_THROW_ON_ERROR), true) : [];
        if (! $infos || $infos[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction'])
            || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
            throw new SecurityStateUnavailable('Recovery receipt schema mismatch; no repair.');
        }
    }
}
