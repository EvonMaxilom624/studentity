<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticRegistrationSchema
{
    public static function check(Database $security, bool $initialize = false): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic registration namespace required.');
        }
        $db = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        $definitions = [
            'system_ids_v1' => ['required' => ['_id', 'system_id', 'intent_fingerprint', 'state', 'revision', 'created_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'system_id' => ['bsonType' => 'string'], 'intent_fingerprint' => ['bsonType' => 'string'],
                'state' => ['enum' => ['reserved', 'issued', 'retired']], 'revision' => ['bsonType' => 'long', 'minimum' => 1],
                'created_at' => ['bsonType' => 'date'], 'issued_at' => ['bsonType' => 'date'],
            ]],
            'registration_mailbox_v1' => ['required' => ['_id', 'ciphertext', 'created_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'ciphertext' => ['bsonType' => 'binData'], 'created_at' => ['bsonType' => 'date'],
            ]],
        ];
        foreach ($definitions as $name => $shape) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false] + $shape];
            $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            if (! $infos && $initialize) {
                $db->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                if ($name === 'system_ids_v1') {
                    $db->selectCollection($name)->createIndex(['system_id' => 1], ['name' => 'uq_synthetic_system_id', 'unique' => true]);
                }
                $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            }
            if (! $infos || $infos[0]->getType() !== 'collection') {
                throw new SecurityStateUnavailable('Initialize synthetic registration schema.');
            }
            $options = json_decode(json_encode($infos[0]->getOptions()), true);
            if (($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Registration schema mismatch; no repair.');
            }
            if ($name === 'system_ids_v1') {
                $found = false;
                foreach ($db->selectCollection($name)->listIndexes() as $index) {
                    if ($index->getKey() === ['system_id' => 1] && $index->isUnique() && ! $index->isSparse() && ! isset($index['partialFilterExpression']) && ! isset($index['collation']) && ! isset($index['hidden'])) {
                        $found = true;
                    }
                }
                if (! $found) {
                    throw new SecurityStateUnavailable('Nonrecycling issuer index required.');
                }
            }
        }
    }
}
