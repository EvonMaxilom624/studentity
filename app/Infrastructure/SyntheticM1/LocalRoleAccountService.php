<?php

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

final class LocalRoleAccountService
{
    public function __construct(private SyntheticStaffAccess $access) {}

    private function password(#[\SensitiveParameter] string $value): void
    {
        abort_if(strlen($value) < 16 || strlen($value) > 72 || str_contains($value, chr(0)), 422);
    }

    /** Explicit console-only enrollment. Never silently overwrites an existing identity. */
    public function provision(string $role, #[\SensitiveParameter] ?string $temporary = null): array
    {
        $alias = LocalRoleAccounts::alias($role);
        LocalRoleAccounts::schema($this->access->db());
        $temporary ??= bin2hex(random_bytes(32));
        $this->password($temporary);
        $hash = Hash::make($temporary, ['rounds' => 12]);

        return $this->access->run(function (Session $tx) use ($role, $alias, $hash) {
            $db = $this->access->db();
            $authority = $this->access->authority();
            $options = ['session' => $tx];
            $scope = LocalRoleAccounts::scope();
            $control = $authority->selectCollection('local_test_account_controls_v1')->findOneAndUpdate(['_id' => $scope],
                ['$setOnInsert' => ['program_id' => (string) Str::uuid(), 'created_at' => $this->access->now()], '$inc' => ['revision' => 1]],
                $options + ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
            $existing = $authority->selectCollection('local_test_accounts_v1')->findOne(['scope' => $scope, 'role' => $role], $options);
            abort_if($existing !== null, 409, 'Local role already exists; never reset it by rerunning provisioning.');
            abort_if($db->selectCollection('user_emails')->findOne(['email_normalized' => $alias], $options), 409);
            $id = (string) Str::uuid();
            $credential = (string) Str::uuid();
            $now = $this->access->now();
            $db->selectCollection('users')->insertOne(['_id' => $id, 'kind' => $role, 'account_state' => $role === 'student' ? 'provisional' : 'active',
                'security_epoch' => new Int64(1), 'local_test_account' => true, 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1], $options);
            $db->selectCollection('credentials')->insertOne(['_id' => $credential, 'user_id' => $id, 'credential_type' => 'password', 'secret_hash' => $hash, 'created_at' => $now, 'schema_version' => 1], $options);
            $permissions = ['account.read' => true];
            if ($role === 'system_admin') {
                foreach (['admin.invite', 'admin.revoke', 'admin.duplicates', 'admin.recovery', 'student.read', 'student.verify'] as $ability) {
                    $permissions[$ability] = true;
                }
            }
            if ($role === 'coordinator') {
                $permissions += ['student.read' => true, 'student.verify' => true];
            }
            $grant = ['_id' => (string) Str::uuid(), 'user_id' => $id, 'role_name' => $role, 'permission_set' => (object) $permissions,
                'is_active' => true, 'granted_at' => $now, 'schema_version' => 1];
            if ($role !== 'system_admin') {
                $grant['program_id'] = $control['program_id'];
            }
            $db->selectCollection('role_grants')->insertOne($grant, $options);
            $state = new SyntheticAccountState($db);
            $context = $state->context($id, $tx);
            $state->bootstrap($context, $tx);
            $authority->selectCollection('accounts')->updateOne(['_id' => $id], ['$set' => ['local_test_alias' => $alias]], $options);
            $authority->selectCollection('local_test_accounts_v1')->insertOne(['_id' => $id, 'scope' => $scope, 'alias' => $alias, 'role' => $role,
                'state' => 'pending', 'credential_id' => $credential, 'created_at' => $now, 'expires_at' => new UTCDateTime((int) (string) $now + 86400000), 'source_hash' => LocalRoleAccounts::SOURCE_HASH], $options);
            $this->access->audit($context, 'local_test.account.provision', $id, $tx);

            return ['id' => $id, 'alias' => $alias, 'role' => $role, 'passwordSetupRequired' => true, 'programId' => $role === 'system_admin' ? null : $control['program_id']];
        });
    }

    /** Allows the owner to issue a new temporary password ONLY while initial setup is pending. */
    public function prepare(string $role, #[\SensitiveParameter] string $temporary): array
    {
        $this->password($temporary);
        LocalRoleAccounts::schema($this->access->db());
        $alias = LocalRoleAccounts::alias($role);
        $row = $this->access->authority()->selectCollection('local_test_accounts_v1')->findOne(['scope' => LocalRoleAccounts::scope(), 'role' => $role]);
        if (! $row) {
            return $this->provision($role, $temporary);
        }

        return $this->rotate($alias, null, $temporary, true);
    }

    public function finish(string $alias, #[\SensitiveParameter] string $temporary, #[\SensitiveParameter] string $password): array
    {
        $this->password($temporary);
        $this->password($password);
        abort_if(hash_equals($temporary, $password), 422);
        LocalRoleAccounts::schema($this->access->db());

        return $this->rotate(strtolower(trim($alias)), $temporary, $password, false);
    }

    private function rotate(string $alias, #[\SensitiveParameter] ?string $oldPassword, #[\SensitiveParameter] string $newPassword, bool $prepare): array
    {
        $authority = $this->access->authority();
        $db = $this->access->db();
        $row = $authority->selectCollection('local_test_accounts_v1')->findOne(['scope' => LocalRoleAccounts::scope(), 'alias' => $alias]);
        $credential = $row ? $db->selectCollection('credentials')->findOne(['_id' => $row['credential_id'], 'invalidated_at' => ['$exists' => false]]) : null;
        $dummy = Hash::make('local-setup-noncredential-placeholder', ['rounds' => 12]);
        $valid = Hash::check($oldPassword ?? '', $credential['secret_hash'] ?? $dummy);
        abort_unless($row && $credential && ($prepare || $valid), 401);
        $hash = Hash::make($newPassword, ['rounds' => 12]);

        return $this->access->run(function (Session $tx) use ($db, $authority, $row, $credential, $hash, $prepare) {
            $options = ['session' => $tx];
            $now = $this->access->now();
            $pin = $authority->selectCollection('accounts')->findOne(['_id' => $row['_id']], $options);
            abort_unless($pin && SyntheticAccountState::emailSafe($db, $row['_id'], $tx), 503);
            $state = new SyntheticAccountState($db);
            $context = $state->lock($row['_id'], (int) $pin['epoch'], $tx);
            abort_unless(in_array($context->accountState, ['active', 'provisional'], true), 401);
            abort_unless(hash_equals($pin['authorization'], $context->authorizationDigest()) && hash_equals($pin['credential_fingerprint'], SyntheticAccountState::credentialFingerprint($db, $row['_id'], $tx))
                && ($pin['local_test_alias'] ?? null) === $row['alias'] && $context->kind->value === $row['role'], 503);
            abort_unless($db->selectCollection('users')->findOne(['_id' => $row['_id'], 'local_test_account' => true], $options), 503);
            abort_unless(array_filter($context->grants, fn ($grant) => $grant->role->value === $row['role'] && ($grant->permissions['account.read'] ?? false) === true), 403);
            $filter = ['_id' => $row['_id'], 'scope' => LocalRoleAccounts::scope(), 'state' => 'pending', 'credential_id' => $credential['_id']];
            if (! $prepare) {
                $filter['$expr'] = ['$gt' => ['$expires_at', '$$NOW']];
            }
            $nextId = (string) Str::uuid();
            $changed = $authority->selectCollection('local_test_accounts_v1')->updateOne($filter, ['$set' => ['state' => $prepare ? 'pending' : 'completed', 'credential_id' => $nextId,
                'expires_at' => new UTCDateTime((int) (string) $now + 86400000)]], $options);
            abort_unless($changed->getModifiedCount() === 1, 409);
            $old = $db->selectCollection('credentials')->updateOne(['_id' => $credential['_id'], 'user_id' => $row['_id'], 'invalidated_at' => ['$exists' => false]], ['$set' => ['invalidated_at' => $now]], $options);
            abort_unless($old->getModifiedCount() === 1, 409);
            $db->selectCollection('credentials')->insertOne(['_id' => $nextId, 'user_id' => $row['_id'], 'credential_type' => 'password', 'secret_hash' => $hash, 'created_at' => $now, 'schema_version' => 1], $options);
            $db->selectCollection('users')->updateOne(['_id' => $row['_id']], ['$set' => ['security_epoch' => new Int64($context->securityEpoch + 1), 'updated_at' => $now]], $options);
            $next = $state->context($row['_id'], $tx);
            $pinUpdate = $authority->selectCollection('accounts')->updateOne(['_id' => $row['_id'], 'epoch' => $context->securityEpoch], ['$set' => ['epoch' => $next->securityEpoch,
                'authorization' => $next->authorizationDigest(), 'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($db, $row['_id'], $tx)]], $options);
            abort_unless($pinUpdate->getModifiedCount() === 1, 409);
            $db->selectCollection('user_sessions')->updateMany(['user_id' => $row['_id'], 'revoked_at' => ['$exists' => false]], ['$set' => ['revoked_at' => $now]], $options);
            $authority->selectCollection('sessions')->updateMany(['user' => $row['_id']], ['$set' => ['revoked' => true]], $options);
            if (! $prepare && $row['role'] !== 'student') {
                $authority->selectCollection('mfa_bootstrap_permits_v1')->insertOne(['_id' => $row['_id'], 'state' => 'open', 'generation' => 1,
                    'expires_at' => new UTCDateTime((int) (string) $now + 86400000)], $options);
            }
            $this->access->audit($next, $prepare ? 'local_test.password.prepare' : 'local_test.password.setup', $row['_id'], $tx);

            return ['id' => $row['_id'], 'alias' => $row['alias'], 'passwordSetupRequired' => $prepare, 'signInRequired' => true, 'mfaRequired' => $row['role'] !== 'student'];
        });
    }
}
