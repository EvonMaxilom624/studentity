<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticAuthSchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic namespace required.');
        }
        $db = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        $shapes = [
            'authentication_mailbox_v1' => ['required' => ['_id', 'ciphertext', 'created_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'ciphertext' => ['bsonType' => 'binData'], 'created_at' => ['bsonType' => 'date'],
            ]],
            'authentication_challenges_v1' => ['required' => ['_id', 'purpose', 'payload_hash', 'state', 'attempts', 'expires_at', 'created_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'purpose' => ['enum' => ['synthetic.auth.login.v1', 'synthetic.auth.reset.v1']],
                'payload_hash' => ['bsonType' => 'string'], 'user_id' => ['bsonType' => 'string'],
                'state' => ['enum' => ['pending', 'consumed']], 'attempts' => ['bsonType' => 'int', 'minimum' => 0, 'maximum' => 5],
                'expires_at' => ['bsonType' => 'date'], 'created_at' => ['bsonType' => 'date'], 'consumed_at' => ['bsonType' => 'date'],
            ]],
        ];
        foreach ($shapes as $name => $shape) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false] + $shape];
            $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            if (! $infos && $initialize) {
                $db->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $infos = iterator_to_array($db->listCollections(['filter' => ['name' => $name]]));
            }
            $options = $infos ? json_decode(json_encode($infos[0]->getOptions()), true) : [];
            if (! $infos || $infos[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction'])
                || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Synthetic authentication schema mismatch; no repair.');
            }
        }
    }
}
