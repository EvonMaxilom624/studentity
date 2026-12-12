<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use MongoDB\Database;
use MongoDB\Driver\ReadPreference;

/** Explicit additive initialization of the synthetic namespace, never an accepted catalogue migration. */
final class SyntheticSecuritySchema
{
    private const NAMES = ['users', 'user_emails', 'credentials', 'role_grants', 'user_sessions', 'audit_events', 'official_notice_versions', 'notice_acknowledgments', 'processing_consents', 'auth_challenges', 'student_identifiers', 'coordinator_invitations', 'identity_verifications', 'duplicate_cases', 'program_assignments', 'recovery_cases'];

    public static function check(Database $database, bool $initialize = false): void
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $database->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic namespace required.');
        }
        if (! in_array($database->getManager()->selectServer(new ReadPreference(ReadPreference::PRIMARY))->getHost(), ['127.0.0.1', 'localhost'], true)) {
            throw new SecurityStateUnavailable('Local synthetic primary required.');
        }
        $catalogue = json_decode(file_get_contents(database_path('mongodb/collection_catalogue.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($catalogue['collections'] as $spec) {
            if (! in_array($spec['name'], self::NAMES, true)) {
                continue;
            }
            $infos = iterator_to_array($database->listCollections(['filter' => ['name' => $spec['name']]]));
            if (! $infos && $initialize) {
                $database->createCollection($spec['name'], ['validator' => $spec['validator'], 'validationLevel' => 'strict', 'validationAction' => 'error']);
                $seen = [];
                foreach ($spec['indexes'] as $index) {
                    $identity = $index;
                    unset($identity['name']);
                    $signature = json_encode($identity);
                    if (isset($seen[$signature])) {
                        continue;
                    } $seen[$signature] = true;
                    $keys = $index['keys'];
                    unset($index['keys']);
                    $database->selectCollection($spec['name'])->createIndex($keys, $index);
                }
                $infos = iterator_to_array($database->listCollections(['filter' => ['name' => $spec['name']]]));
            }
            if (! $infos || $infos[0]->getType() !== 'collection') {
                throw new SecurityStateUnavailable('Initialize the isolated synthetic schema first.');
            }
            $options = json_decode(json_encode($infos[0]->getOptions(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            if (array_diff(array_keys($options), ['validator', 'validationLevel', 'validationAction']) || ($options['validator'] ?? null) != $spec['validator'] || ($options['validationLevel'] ?? null) !== 'strict' || ($options['validationAction'] ?? null) !== 'error') {
                throw new SecurityStateUnavailable('Synthetic schema mismatch; no automatic repair.');
            }
            $actual = iterator_to_array($database->selectCollection($spec['name'])->listIndexes());
            foreach ($spec['indexes'] as $required) {
                $found = false;
                foreach ($actual as $index) {
                    $metadata = $index->__debugInfo();
                    if (array_diff(array_keys($metadata), ['v', 'key', 'name', 'unique', 'partialFilterExpression', 'expireAfterSeconds'])) {
                        throw new SecurityStateUnavailable('Unexpected synthetic index options.');
                    }
                    if ((array) $index->getKey() != $required['keys']) {
                        continue;
                    }
                    if (($metadata['unique'] ?? false) !== ($required['unique'] ?? false)) {
                        continue;
                    }
                    $partial = json_decode(json_encode($metadata['partialFilterExpression'] ?? null), true);
                    if ($partial != ($required['partialFilterExpression'] ?? null)) {
                        continue;
                    }
                    if (($metadata['expireAfterSeconds'] ?? null) != ($required['expireAfterSeconds'] ?? null)) {
                        continue;
                    }
                    $found = true;
                    break;
                }
                if (! $found) {
                    throw new SecurityStateUnavailable('Required synthetic index missing; no automatic repair.');
                }
            }
        }
        SyntheticRegistrationSchema::check($database, $initialize);
        SyntheticAuthSchema::check($database, $initialize);
        SyntheticStaffSchema::check($database, $initialize);
        SyntheticIdentitySchema::check($database, $initialize);
        SyntheticRecoverySchema::check($database, $initialize);
        SyntheticPrivilegedRecoverySchema::check($database, $initialize);
        SyntheticRecoveryCompletionSchema::check($database, $initialize);
    }
}
