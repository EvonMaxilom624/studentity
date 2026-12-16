<?php

namespace App\Infrastructure\Development;

use MongoDB\Database;

/** Explicit, additive metadata only. Never reset or repair an existing database. */
final class DevelopmentSchema
{
    private static function definitions(): array
    {
        return [
            'development_accounts' => ['required' => ['_id', 'email', 'password', 'role', 'enabled', 'created_at', 'updated_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'email' => ['bsonType' => 'string'], 'password' => ['bsonType' => 'string'],
                'role' => ['enum' => ['developer', 'reviewer']], 'enabled' => ['bsonType' => 'bool'],
                'created_at' => ['bsonType' => 'date'], 'updated_at' => ['bsonType' => 'date']]],
            'development_sessions' => ['required' => ['_id', 'payload', 'last_activity', 'expires_at'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'payload' => ['bsonType' => 'binData'], 'last_activity' => ['bsonType' => 'date'], 'expires_at' => ['bsonType' => 'date']]],
            'development_profile_revisions' => ['required' => ['_id', 'account_id', 'revision', 'request_id', 'form_version', 'definition_hash', 'content_binding', 'ciphertext', 'created_at', 'actor_role', 'action'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'account_id' => ['bsonType' => 'string'],
                'revision' => ['bsonType' => ['int', 'long'], 'minimum' => 1], 'request_id' => ['bsonType' => 'string'],
                'form_version' => ['enum' => ['reviewer-draft-v1']], 'definition_hash' => ['bsonType' => 'string'],
                'content_binding' => ['bsonType' => 'string'], 'ciphertext' => ['bsonType' => 'binData'],
                'created_at' => ['bsonType' => 'date'], 'actor_role' => ['enum' => ['developer', 'reviewer']],
                'action' => ['enum' => ['profile.draft.saved']],
            ]],
            'development_login_limits' => ['required' => ['_id', 'attempts', 'expires'], 'properties' => [
                '_id' => ['bsonType' => 'string'], 'attempts' => ['bsonType' => ['int', 'long']], 'expires' => ['bsonType' => 'date']]],
        ];
    }

    public static function initialize(Database $db): void
    {
        self::namespace($db);
        $existing = iterator_to_array($db->listCollectionNames(), false);
        if (array_diff($existing, array_keys(self::definitions()))) {
            throw new \LogicException('Development database contains unapproved collections.');
        }
        foreach (self::definitions() as $name => $definition) {
            if (! in_array($name, $existing, true)) {
                $db->createCollection($name, ['validator' => ['$jsonSchema' => ['bsonType' => 'object', ...$definition]], 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $collection = $db->selectCollection($name);
                foreach (self::indexes()[$name] as $index) {
                    $keys = $index['key'];
                    unset($index['key']);
                    $collection->createIndex($keys, $index);
                }
            }
        }
        self::assertReady($db);
    }

    public static function assertReady(Database $db): void
    {
        self::namespace($db);
        $hello = iterator_to_array($db->command(['hello' => 1]), false)[0];
        if (($hello['isWritablePrimary'] ?? false) !== true || empty($hello['setName']) || ! isset($hello['logicalSessionTimeoutMinutes'])) {
            throw new \LogicException('Transaction-capable MongoDB primary required.');
        }
        $collections = [];
        foreach ($db->listCollections() as $collection) {
            $collections[$collection->getName()] = $collection;
        }
        if (array_diff(array_keys($collections), array_keys(self::definitions()))) {
            throw new \LogicException('Unapproved development collections.');
        }
        foreach (self::definitions() as $name => $definition) {
            if (! isset($collections[$name])) {
                throw new \LogicException('Initialize the development database explicitly.');
            }
            $options = json_decode(json_encode($collections[$name]->getOptions()), true);
            if (($options['validator'] ?? null) !== ['$jsonSchema' => ['bsonType' => 'object', ...$definition]] || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new \LogicException('Development metadata differs; manual review required.');
            }
            $indexes = [];
            foreach ($db->selectCollection($name)->listIndexes() as $index) {
                $indexes[$index->getName()] = $index;
            }
            if (count($indexes) !== count(self::indexes()[$name]) + 1) {
                throw new \LogicException('Unexpected development indexes.');
            }
            foreach (self::indexes()[$name] as $expected) {
                $index = $indexes[$expected['name']] ?? null;
                if (! $index || $index->getKey() !== $expected['key']
                    || (bool) ($index['unique'] ?? false) !== ($expected['unique'] ?? false)
                    || ($index['expireAfterSeconds'] ?? null) !== ($expected['expireAfterSeconds'] ?? null)
                    || isset($index['partialFilterExpression']) || ($index['sparse'] ?? false) || ($index['hidden'] ?? false)) {
                    throw new \LogicException('Development index review required.');
                }
            }
        }
    }

    private static function indexes(): array
    {
        return [
            'development_accounts' => [['key' => ['email' => 1], 'unique' => true, 'name' => 'development_email_unique']],
            'development_sessions' => [['key' => ['expires_at' => 1], 'expireAfterSeconds' => 0, 'name' => 'development_session_expiry']],
            'development_login_limits' => [['key' => ['expires' => 1], 'expireAfterSeconds' => 0, 'name' => 'development_limit_expiry']],
            'development_profile_revisions' => [
                ['key' => ['account_id' => 1, 'revision' => 1], 'unique' => true, 'name' => 'development_profile_revision_unique'],
                ['key' => ['account_id' => 1, 'request_id' => 1], 'unique' => true, 'name' => 'development_profile_request_unique'],
            ],
        ];
    }

    private static function namespace(Database $db): void
    {
        $expected = app()->environment('testing') ? 'studentity_development_test' : 'studentity_development';
        if ($db->getDatabaseName() !== $expected) {
            throw new \LogicException('Isolated development database required.');
        }
    }
}
