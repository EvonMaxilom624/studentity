<?php

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Verification\LocalVerificationTarget;
use Illuminate\Support\Str;
use MongoDB\Database;
use MongoDB\Driver\Session;

/** Local test authority only; never an institutional appointment or verified email. */
final class LocalRoleAccounts
{
    public const ROLES = ['system_admin' => 'admin', 'coordinator' => 'coordinator', 'student' => 'student'];

    public const SOURCE_HASH = '9a15bded793763a6494afa9ce634bdd95202dafa69fe583d382f8b255f2465ac';

    public static function enabled(): bool
    {
        return app()->environment('local', 'testing') && config('synthetic_m1.enabled') === true
            && config('synthetic_m1.local_accounts') === true && ! config('synthetic_m1.hosted')
            && ! config('development.enabled') && LocalVerificationTarget::allows(config('synthetic_m1.uri'));
    }

    public static function scope(): string
    {
        if (! self::enabled()) {
            throw new SecurityStateUnavailable('Local test-account runtime required.');
        }
        if (! app()->environment('testing')) {
            return 'owner-local-v1';
        }
        $scope = config('synthetic_m1.local_account_namespace');
        if (! is_string($scope) || ! Str::isUuid($scope)) {
            throw new SecurityStateUnavailable('Isolated test owner required.');
        }

        return $scope;
    }

    public static function authority(Database $security): Database
    {
        if ($security->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Local account database mismatch.');
        }

        return new Database($security->getManager(), 'studentity_synthetic_m1_authority');
    }

    public static function alias(string $role): string
    {
        if (! isset(self::ROLES[$role])) {
            throw new \InvalidArgumentException('Unsupported local role.');
        }

        return self::ROLES[$role].(app()->environment('testing') ? '+'.self::scope() : '').'@studentity.test';
    }

    public static function aliasId(Database $db, string $alias): ?string
    {
        if (! self::enabled()) {
            return null;
        }

        return self::authority($db)->selectCollection('local_test_accounts_v1')->findOne(['scope' => self::scope(), 'alias' => $alias])['_id'] ?? null;
    }

    public static function ready(Database $db, string $user, ?Session $tx = null): bool
    {
        $options = $tx ? ['session' => $tx] : [];
        $account = $db->selectCollection('users')->findOne(['_id' => $user], $options);
        $anchor = self::authority($db)->selectCollection('accounts')->findOne(['_id' => $user], $options);
        if (! ($account['local_test_account'] ?? false) && ! isset($anchor['local_test_alias'])) {
            return true;
        }
        if (! self::enabled()) {
            return false;
        }
        $registry = self::authority($db)->selectCollection('local_test_accounts_v1')->findOne(['_id' => $user, 'scope' => self::scope()], $options);
        if (! $registry || ! ($account['local_test_account'] ?? false) || ($anchor['local_test_alias'] ?? null) !== $registry['alias']
            || $registry['role'] !== $account['kind']) {
            throw new SecurityStateUnavailable('Local test-account custody mismatch.');
        }

        return $registry['state'] === 'completed';
    }

    public static function schema(Database $db, bool $initialize = false): void
    {
        self::scope();
        SyntheticRuntime::assertPrimary($db);
        $authority = self::authority($db);
        $string = ['bsonType' => 'string'];
        $date = ['bsonType' => 'date'];
        $schemas = [
            'local_test_account_controls_v1' => ['_id' => $string, 'program_id' => $string, 'revision' => ['bsonType' => 'int'], 'created_at' => $date],
            'local_test_accounts_v1' => ['_id' => $string, 'scope' => $string, 'alias' => $string, 'role' => ['enum' => array_keys(self::ROLES)],
                'state' => ['enum' => ['pending', 'completed']], 'credential_id' => $string, 'created_at' => $date, 'expires_at' => $date,
                'source_hash' => ['enum' => [self::SOURCE_HASH]]],
        ];
        foreach ($schemas as $name => $properties) {
            $validator = ['$jsonSchema' => ['bsonType' => 'object', 'required' => array_keys($properties), 'properties' => $properties, 'additionalProperties' => false]];
            $infos = iterator_to_array($authority->listCollections(['filter' => ['name' => $name]]), false);
            if (! $infos && $initialize) {
                $authority->createCollection($name, ['validator' => $validator, 'validationLevel' => 'strict', 'validationAction' => 'error']);
                if ($name === 'local_test_accounts_v1') {
                    $authority->selectCollection($name)->createIndexes([
                        ['key' => ['scope' => 1, 'role' => 1], 'name' => 'local_test_role_unique', 'unique' => true],
                        ['key' => ['alias' => 1], 'name' => 'local_test_alias_unique', 'unique' => true],
                    ]);
                }
                $infos = iterator_to_array($authority->listCollections(['filter' => ['name' => $name]]), false);
            }
            $options = $infos ? json_decode(json_encode($infos[0]->getOptions()), true) : [];
            if (! $infos || $infos[0]->getType() !== 'collection' || ($options['validator'] ?? null) !== $validator
                || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Initialize/review local account metadata explicitly.');
            }
            if ($name === 'local_test_account_controls_v1' && count(iterator_to_array($authority->selectCollection($name)->listIndexes(), false)) !== 1) {
                throw new SecurityStateUnavailable('Unexpected local control indexes.');
            }
            if ($name === 'local_test_accounts_v1') {
                $indexes = iterator_to_array($authority->selectCollection($name)->listIndexes(), false);
                if (count($indexes) !== 3) {
                    throw new SecurityStateUnavailable('Unexpected local account indexes.');
                }
                foreach (['local_test_role_unique' => ['scope' => 1, 'role' => 1], 'local_test_alias_unique' => ['alias' => 1]] as $indexName => $key) {
                    if (! array_filter($indexes, fn ($index) => $index->getName() === $indexName && $index->getKey() === $key
                        && ($index['unique'] ?? false) === true && ! isset($index['partialFilterExpression']) && ! isset($index['expireAfterSeconds']) && ! ($index['sparse'] ?? false) && ! ($index['hidden'] ?? false))) {
                        throw new SecurityStateUnavailable('Local account unique index mismatch.');
                    }
                }
            }
        }
    }
}
