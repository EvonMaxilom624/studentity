<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;

final class SyntheticStaffSchema
{
    public static function check(Database $security, bool $initialize): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic namespace required.');
        }
        $string = ['bsonType' => 'string'];
        $date = ['bsonType' => 'date'];
        $integer = ['bsonType' => 'int'];
        $long = ['bsonType' => 'long'];
        $shapes = [
            'mfa_bootstrap_permits_v1' => ['_id' => $string, 'state' => ['enum' => ['open', 'consumed']], 'generation' => $integer, 'expires_at' => $date],
            'mfa_enrollments_v1' => ['_id' => $string, 'user_id' => $string, 'session_digest' => $string, 'epoch' => $long, 'generation' => $integer, 'payload_hash' => $string, 'state' => ['enum' => ['pending', 'consumed']], 'attempts' => $integer, 'expires_at' => $date],
            'mfa_credentials_v1' => ['_id' => $string, 'credential_id' => $string, 'generation' => $integer, 'secret_hash' => $string, 'last_step' => $long],
            'mfa_attempt_limits_v1' => ['_id' => $string, 'attempts' => $integer, 'expires' => $date],
            'staff_invitations_v1' => ['_id' => $string, 'payload_hash' => $string, 'state' => ['enum' => ['pending', 'consumed']], 'attempts' => $integer, 'expires_at' => $date],
        ];
        $database = new Database($security->getManager(), 'studentity_synthetic_m1_authority');
        foreach ($shapes as $name => $properties) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'required' => array_keys($properties), 'properties' => $properties, 'additionalProperties' => false]];
            $infos = iterator_to_array($database->listCollections(['filter' => ['name' => $name]]));
            if (! $infos && $initialize) {
                $database->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $infos = iterator_to_array($database->listCollections(['filter' => ['name' => $name]]));
            }
            $options = $infos ? json_decode(json_encode($infos[0]->getOptions()), true) : [];
            if (! $infos || $infos[0]->getType() !== 'collection' || array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction'])
                || ($options['validator'] ?? null) != $validator || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Synthetic staff schema mismatch; no automatic repair.');
            }
        }
    }
}
