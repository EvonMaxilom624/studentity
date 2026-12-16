<?php

namespace App\Infrastructure\Development;

use App\Infrastructure\Verification\LocalVerificationTarget;
use MongoDB\Database;

/** Separate local-only namespace. Never modifies accepted M0 or hosted development metadata. */
final class LocalProfileSchema
{
    public static function enabled(): bool
    {
        return config('development.enabled') === true && config('development.local_profiles_enabled') === true
            && app()->environment('local', 'testing') && LocalVerificationTarget::allows(config('development.uri'));
    }

    public static function database(): Database
    {
        if (! self::enabled()) {
            throw new \LogicException('Local solo testing is disabled.');
        }
        $manager = app('db')->connection('development')->getDatabase()->getManager();

        return new Database($manager, app()->environment('testing') ? 'studentity_local_profiles_test' : 'studentity_local_profiles');
    }

    private static function definition(): array
    {
        return ['$jsonSchema' => ['bsonType' => 'object', 'additionalProperties' => false,
            'required' => ['_id', 'account_id', 'revision', 'request_id', 'form_version', 'definition_hash', 'content_binding', 'ciphertext', 'created_at', 'actor_role', 'action'],
            'properties' => [
                '_id' => ['bsonType' => 'string'], 'account_id' => ['bsonType' => 'string'],
                'revision' => ['bsonType' => ['int', 'long'], 'minimum' => 1], 'request_id' => ['bsonType' => 'string'],
                'form_version' => ['enum' => [LocalProfileForm::VERSION]], 'definition_hash' => ['bsonType' => 'string'],
                'content_binding' => ['bsonType' => 'string'], 'ciphertext' => ['bsonType' => 'binData'],
                'created_at' => ['bsonType' => 'date'], 'actor_role' => ['enum' => ['developer', 'reviewer']],
                'action' => ['enum' => ['profile.draft.saved']],
            ]]];
    }

    public static function initialize(): void
    {
        $db = self::database();
        self::namespace($db);
        if (! in_array('profile_revisions', iterator_to_array($db->listCollectionNames(), false), true)) {
            $db->createCollection('profile_revisions', ['validator' => self::definition(), 'validationLevel' => 'strict', 'validationAction' => 'error']);
            $db->selectCollection('profile_revisions')->createIndexes([
                ['key' => ['account_id' => 1, 'revision' => 1], 'unique' => true, 'name' => 'local_profile_revision_unique'],
                ['key' => ['account_id' => 1, 'request_id' => 1], 'unique' => true, 'name' => 'local_profile_request_unique'],
            ]);
        }
        self::assertReady($db);
    }

    private static function namespace(Database $db): void
    {
        $expected = app()->environment('testing') ? 'studentity_local_profiles_test' : 'studentity_local_profiles';
        if (! self::enabled() || $db->getDatabaseName() !== $expected || array_diff(iterator_to_array($db->listCollectionNames(), false), ['profile_revisions'])) {
            throw new \LogicException('Isolated local profile namespace required.');
        }
        $hello = iterator_to_array($db->command(['hello' => 1]), false)[0];
        if (($hello['isWritablePrimary'] ?? false) !== true || ($hello['setName'] ?? null) !== 'rs0') {
            throw new \LogicException('Local rs0 primary required.');
        }
    }

    public static function assertReady(Database $db): void
    {
        self::namespace($db);
        $infos = iterator_to_array($db->listCollections(['filter' => ['name' => 'profile_revisions']]), false);
        if (count($infos) !== 1) {
            throw new \LogicException('Initialize local profile metadata explicitly.');
        }
        $options = json_decode(json_encode($infos[0]->getOptions()), true);
        if ($infos[0]->getType() !== 'collection' || $options !== ['validator' => self::definition(), 'validationLevel' => 'strict', 'validationAction' => 'error']) {
            throw new \LogicException('Local profile metadata differs; no automatic repair.');
        }
        $indexes = iterator_to_array($db->selectCollection('profile_revisions')->listIndexes(), false);
        if (count($indexes) !== 3) {
            throw new \LogicException('Unexpected local profile indexes.');
        }
        foreach (['local_profile_revision_unique' => ['account_id' => 1, 'revision' => 1],
            'local_profile_request_unique' => ['account_id' => 1, 'request_id' => 1]] as $name => $key) {
            $matches = array_filter($indexes, fn ($index) => $index->getName() === $name && $index->getKey() === $key
                && ($index['unique'] ?? false) === true && ! isset($index['expireAfterSeconds']) && ! isset($index['partialFilterExpression'])
                && ! ($index['sparse'] ?? false) && ! ($index['hidden'] ?? false));
            if (count($matches) !== 1) {
                throw new \LogicException('Local profile unique index mismatch.');
            }
        }
    }
}
