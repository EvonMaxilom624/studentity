<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Models\AuthenticatedUser;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use MongoDB\Database;

final class SyntheticCredentialProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $alias = $credentials['identifier'] ?? null;
        if (! is_string($alias) || strlen($alias) > 254 || trim($alias) === '') {
            return new AuthenticatedUser;
        }
        $alias = trim($alias);
        $db = app('db')->connection('mongodb')->getDatabase();
        $ids = [];
        $localId = LocalRoleAccounts::aliasId($db, strtolower($alias));
        if ($localId !== null) {
            $ids[$localId] = true;
        }
        $studentOnly = false;
        foreach ($db->selectCollection('user_emails')->find([
            'email_normalized' => strtolower($alias), 'is_current' => true,
            'verified_at' => ['$exists' => true], 'retired_at' => ['$exists' => false],
        ]) as $row) {
            $ids[(string) $row['user_id']] = true;
        }
        foreach ($db->selectCollection('users')->find(['system_id' => $alias, 'kind' => 'student']) as $row) {
            $ids[(string) $row['_id']] = true;
            $studentOnly = true;
        }
        // Use the stored normalized university value exactly; do not invent an institutional case policy.
        foreach ($db->selectCollection('student_identifiers')->find([
            'identifier_type' => 'university_id', 'identifier_value_normalized' => $alias,
            'is_current' => true, 'verified_at' => ['$exists' => true], 'retired_at' => ['$exists' => false],
        ]) as $row) {
            $ids[(string) $row['student_id']] = true;
            $studentOnly = true;
        }
        if (count($ids) !== 1) {
            return new AuthenticatedUser;
        }
        $user = AuthenticatedUser::find(array_key_first($ids));
        $eligible = $user && ($user->kind === 'student'
            ? in_array($user->account_state, ['active', 'provisional', 'inactive', 'withdrawn', 'graduated'], true)
            : ! $studentOnly && $user->account_state === 'active');

        // A non-persisted identity reaches the same password-work path but can never authenticate.
        return $eligible ? $user : new AuthenticatedUser;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials)
    {
        $password = $credentials['password'] ?? null;
        $rows = app('db')->connection('mongodb')->getDatabase()->selectCollection('credentials')->find([
            'user_id' => (string) $user->getAuthIdentifier(), 'credential_type' => 'password',
            'invalidated_at' => ['$exists' => false],
        ], ['limit' => 2])->toArray();
        // Every candidate pays one hash creation and one check, including missing/ambiguous identities.
        // Laravel's failed-attempt timebox also remains enabled; exact constant timing is not claimed.
        $dummy = $this->hasher->make('synthetic-noncredential-placeholder');
        $stored = count($rows) === 1 ? ($rows[0]['secret_hash'] ?? null) : null;
        $validHash = is_string($stored) && password_get_info($stored)['algo'] !== null
            && password_get_info($stored)['algoName'] === password_get_info($dummy)['algoName'];
        $validPassword = is_string($password) && strlen($password) <= 72;
        $matches = $this->hasher->check($validPassword ? $password : '', $validHash ? $stored : $dummy);

        $database = app('db')->connection('mongodb')->getDatabase();
        $checkpoint = (new Database($database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('accounts')->findOne(['_id' => (string) $user->getAuthIdentifier()]);
        $currentCredential = SyntheticAccountState::emailSafe($database, (string) $user->getAuthIdentifier()) && $checkpoint && hash_equals($checkpoint['credential_fingerprint'] ?? '', SyntheticAccountState::fingerprint($rows));

        return $user instanceof AuthenticatedUser && $user->exists && $validHash && $validPassword && $matches && $currentCredential && LocalRoleAccounts::ready($database, (string) $user->getAuthIdentifier());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false) {}
}
