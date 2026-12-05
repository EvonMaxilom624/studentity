<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

final class SyntheticCoordinatorService
{
    private const PERMISSIONS = ['account.read', 'student.read', 'identity.review'];

    public function __construct(private SyntheticStaffAccess $access, private SyntheticAuthCrypto $crypto, private ?\Closure $beforeConsume = null) {}

    private function programme(string $program, string $namespace, Session $tx): void
    {
        $locked = $this->access->authority()->selectCollection('academic_catalogue')->updateOne([
            '_id' => $namespace, 'programDepartments.'.$program => ['$type' => 'string'],
        ], ['$inc' => ['admission_revision' => 1]], ['session' => $tx]);
        abort_unless($locked->getMatchedCount() === 1, 409);
    }

    public function invite(string $actor, string $sessionDigest, #[\SensitiveParameter] array $input): array
    {
        abort_unless(Str::isUuid($input['programId'] ?? '') && is_string($input['email'] ?? null) && str_ends_with(strtolower($input['email']), '@example.invalid'), 422);
        $permissions = $input['permissionKeys'] ?? self::PERMISSIONS;
        abort_unless(is_array($permissions) && $permissions && array_diff($permissions, self::PERMISSIONS) === [], 422);
        $permissions = array_values(array_unique(array_merge(['account.read'], $permissions)));
        sort($permissions);
        $cipher = $this->crypto->cipher();

        return $this->access->run(function (Session $tx) use ($actor, $sessionDigest, $input, $permissions, $cipher): array {
            $context = $this->access->admin($actor, $sessionDigest, 'admin.invite', $tx);
            $namespace = config('synthetic_m1.notice_namespace', 'runtime');
            $this->programme($input['programId'], $namespace, $tx);
            $email = strtolower(trim($input['email']));
            abort_if($this->access->db()->selectCollection('user_emails')->findOne(['email_normalized' => $email], ['session' => $tx]) !== null, 409);
            $id = (string) Str::uuid();
            $token = $id.'.'.bin2hex(random_bytes(32));
            $expires = new UTCDateTime((int) (string) $this->access->now() + 900000);
            $wire = json_encode(['email' => $email, 'programId' => $input['programId'], 'permissionKeys' => $permissions, 'invitedBy' => $actor,
                'issuerEpoch' => $context->securityEpoch, 'issuerAuthorization' => $context->authorizationDigest(), 'namespace' => $namespace], JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $wire);
            $this->access->db()->selectCollection('coordinator_invitations')->insertOne([
                '_id' => $id, 'program_id' => $input['programId'], 'invited_email' => $email, 'token_digest' => new Binary($this->crypto->digest($id, 'coordinator-invite', $hash, $token)),
                'invited_by' => $actor, 'expires_at' => $expires, 'created_at' => $this->access->now(), 'schema_version' => 1, 'payload_hash' => $hash, 'payload_key_id' => $cipher->keyId,
                'protected_payload' => $cipher->seal($wire, 'synthetic.staff.invite.payload.v1:'.$id.':'.$hash),
            ], ['session' => $tx]);
            $this->access->authority()->selectCollection('staff_invitations_v1')->insertOne(['_id' => $id, 'payload_hash' => $hash, 'state' => 'pending', 'attempts' => 0, 'expires_at' => $expires], ['session' => $tx]);
            $this->access->authority()->selectCollection('authentication_mailbox_v1')->insertOne([
                '_id' => $id, 'created_at' => $this->access->now(), 'ciphertext' => $cipher->seal(json_encode(['recipient' => $email, 'token' => $token], JSON_THROW_ON_ERROR), 'synthetic.staff.invite.mail.v1:'.$id),
            ], ['session' => $tx]);
            $this->access->audit($context, 'admin.invite', $id, $tx);

            return ['id' => $id];
        });
    }

    public function accept(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): array
    {
        abort_unless(preg_match('/\A([a-f0-9-]{36})\.[a-f0-9]{64}\z/D', $token, $parts), 401);
        abort_if(mb_strlen($password) < 10 || strlen($password) > 72 || str_contains($password, chr(0)), 422);
        $id = $parts[1];
        $fence = $this->access->authority()->selectCollection('staff_invitations_v1')->findOneAndUpdate([
            '_id' => $id, 'state' => 'pending', 'attempts' => ['$lt' => 5], '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
        ], ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_if($fence === null, 401);
        $row = $this->access->db()->selectCollection('coordinator_invitations')->findOne(['_id' => $id, 'accepted_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]]);
        abort_unless($row && hash_equals($row['payload_hash'], $fence['payload_hash']) && hash_equals($row['token_digest']->getData(), $this->crypto->digest($id, 'coordinator-invite', $row['payload_hash'], $token)), 401);
        $cipher = $this->crypto->cipher();
        try {
            $wire = $cipher->open($row['protected_payload'], $row['payload_key_id'], 'synthetic.staff.invite.payload.v1:'.$id.':'.$row['payload_hash']);
            abort_unless(hash_equals($row['payload_hash'], hash('sha256', $wire)), 401);
            $payload = json_decode($wire, true, 32, JSON_THROW_ON_ERROR);
        } catch (\RuntimeException|\JsonException) {
            abort(401);
        }
        $hash = app('hash')->make($password);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($id, $row, $payload, $hash): array {
            $state = new SyntheticAccountState($this->access->db());
            $issuer = $state->lock($payload['invitedBy'], $payload['issuerEpoch'], $tx);
            $state->checkpoint($issuer, $tx);
            abort_unless($issuer->kind->value === 'system_admin' && $issuer->accountState === 'active' && hash_equals($payload['issuerAuthorization'], $issuer->authorizationDigest()), 403);
            $allowed = false;
            foreach ($issuer->grants as $grant) {
                if ($grant->role->value === 'system_admin' && $grant->programId === null && ($grant->permissions['admin.invite'] ?? false) === true) {
                    $allowed = true;
                }
            }
            abort_unless($allowed, 403);
            $this->programme($payload['programId'], $payload['namespace'], $tx);
            $locked = $this->access->authority()->selectCollection('staff_invitations_v1')->updateOne([
                '_id' => $id, 'payload_hash' => $row['payload_hash'], 'state' => 'pending', '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            abort_unless($locked->getMatchedCount() === 1, 401);
            $accepted = $this->access->db()->selectCollection('coordinator_invitations')->updateOne([
                '_id' => $id, 'payload_hash' => $row['payload_hash'], 'token_digest' => $row['token_digest'], 'protected_payload' => $row['protected_payload'],
                'accepted_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['$set' => ['accepted_at' => $this->access->now()]], ['session' => $tx]);
            abort_unless($accepted->getMatchedCount() === 1, 401);
            abort_if($this->access->db()->selectCollection('user_emails')->findOne(['email_normalized' => $payload['email']], ['session' => $tx]) !== null, 409);
            $now = $this->access->now();
            $this->access->db()->selectCollection('users')->insertOne(['_id' => $id, 'kind' => 'coordinator', 'account_state' => 'active', 'security_epoch' => new Int64(0), 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $this->access->db()->selectCollection('user_emails')->insertOne([
                '_id' => (string) Str::uuid(), 'user_id' => $id, 'email' => $payload['email'], 'email_normalized' => $payload['email'], 'is_current' => true, 'is_primary' => true, 'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1,
            ], ['session' => $tx]);
            $this->access->db()->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'credential_type' => 'password', 'secret_hash' => $hash, 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $this->access->db()->selectCollection('role_grants')->insertOne([
                '_id' => (string) Str::uuid(), 'user_id' => $id, 'role_name' => 'coordinator', 'program_id' => $payload['programId'],
                'permission_set' => (object) array_fill_keys($payload['permissionKeys'], true), 'is_active' => true, 'granted_at' => $now, 'granted_by' => $payload['invitedBy'], 'schema_version' => 1,
            ], ['session' => $tx]);
            $state->bootstrap($state->context($id, $tx), $tx);
            $this->access->authority()->selectCollection('mfa_bootstrap_permits_v1')->insertOne(['_id' => $id, 'state' => 'open', 'generation' => 1, 'expires_at' => new UTCDateTime((int) (string) $now + 900000)], ['session' => $tx]);
            $this->access->audit($issuer, 'coordinator.invitation.accept', $id, $tx);

            return ['accepted' => true];
        });
    }

    public function revoke(string $actor, string $digest, string $grantId, #[\SensitiveParameter] array $input): array
    {
        abort_unless(($input['decision'] ?? null) === 'revoke' && is_string($input['reason'] ?? null) && $input['reason'] !== '' && strlen($input['reason']) <= 2000, 422);

        return $this->access->run(function (Session $tx) use ($actor, $digest, $grantId, $input): array {
            $issuer = $this->access->admin($actor, $digest, 'admin.revoke', $tx);
            $grant = $this->access->db()->selectCollection('role_grants')->findOne(['_id' => $grantId, 'is_active' => true, 'revoked_at' => ['$exists' => false]], ['session' => $tx]);
            abort_if($grant === null, 409);
            abort_unless(in_array($grant['role_name'], ['coordinator', 'system_admin'], true), 403);
            // The accepted unique partial index permits one active system administrator only.
            abort_if($grant['role_name'] === 'system_admin', 409);
            $user = $this->access->db()->selectCollection('users')->findOne(['_id' => $grant['user_id']], ['session' => $tx]);
            abort_if($user === null, 409);
            $state = new SyntheticAccountState($this->access->db());
            $before = $state->lock($user['_id'], (int) (string) $user['security_epoch'], $tx);
            $state->checkpoint($before, $tx);
            $now = $this->access->now();
            $revoked = $this->access->db()->selectCollection('role_grants')->updateOne(['_id' => $grantId, 'is_active' => true, 'revoked_at' => ['$exists' => false]], ['$set' => ['is_active' => false, 'revoked_at' => $now, 'revoke_reason' => $input['reason']]], ['session' => $tx]);
            abort_unless($revoked->getMatchedCount() === 1, 409);
            $remaining = $this->access->db()->selectCollection('role_grants')->countDocuments(['user_id' => $user['_id'], 'role_name' => 'coordinator', 'is_active' => true, 'revoked_at' => ['$exists' => false]], ['session' => $tx]);
            $this->access->db()->selectCollection('users')->updateOne(['_id' => $user['_id'], 'security_epoch' => $before->securityEpoch], ['$set' => [
                'security_epoch' => new Int64($before->securityEpoch + 1), 'account_state' => $remaining ? 'active' : 'inactive', 'updated_at' => $now,
            ]], ['session' => $tx]);
            $after = $state->context($user['_id'], $tx);
            $advanced = $this->access->authority()->selectCollection('accounts')->updateOne(['_id' => $user['_id'], 'epoch' => $before->securityEpoch, 'authorization' => $before->authorizationDigest()], ['$set' => ['epoch' => $after->securityEpoch, 'authorization' => $after->authorizationDigest()]], ['session' => $tx]);
            abort_unless($advanced->getMatchedCount() === 1, 409);
            $this->access->db()->selectCollection('user_sessions')->updateMany(['user_id' => $user['_id'], 'revoked_at' => ['$exists' => false]], ['$set' => ['revoked_at' => $now]], ['session' => $tx]);
            $this->access->authority()->selectCollection('sessions')->updateMany(['user' => $user['_id']], ['$set' => ['revoked' => true]], ['session' => $tx]);
            $this->access->db()->selectCollection('auth_challenges')->updateMany(['user_id' => $user['_id'], 'consumed_at' => ['$exists' => false]], ['$set' => ['consumed_at' => $now]], ['session' => $tx]);
            foreach (['authentication_challenges_v1', 'mfa_enrollments_v1'] as $name) {
                $this->access->authority()->selectCollection($name)->updateMany(['user_id' => $user['_id'], 'state' => 'pending'], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            }
            $this->access->authority()->selectCollection('mfa_bootstrap_permits_v1')->updateOne(['_id' => $user['_id'], 'state' => 'open'], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            $this->access->audit($issuer, 'admin.revoke', $user['_id'], $tx);

            return ['accepted' => true];
        });
    }
}
