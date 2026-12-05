<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\Totp;
use App\Domain\Security\AuthorizationContext;
use App\Models\AuthenticatedUser;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

final class SyntheticMfaService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticMfaCrypto $crypto, private ?\Closure $beforeConsume = null) {}

    private function limit(string $user): void
    {
        abort_unless((new SyntheticLoginLimiter($this->access->authority(), 'mfa_attempt_limits_v1'))->attempt('mfa:'.config('synthetic_m1.throttle_namespace', 'runtime').':'.$user), 429, '', ['Retry-After' => '60']);
    }

    public function start(string $userId, string $digest, #[\SensitiveParameter] string $password): array
    {
        $this->limit($userId);
        $user = AuthenticatedUser::find($userId);
        abort_unless($user && (new SyntheticCredentialProvider(app('hash'), AuthenticatedUser::class))->validateCredentials($user, ['password' => $password]), 401);
        $cipher = $this->crypto->cipher();

        return $this->access->run(function (Session $tx) use ($userId, $digest, $cipher): array {
            $context = $this->access->current($userId, $digest, $tx);

            $permit = $this->access->authority()->selectCollection('mfa_bootstrap_permits_v1')->findOne(['_id' => $userId, 'state' => 'open', '$expr' => ['$gt' => ['$expires_at', '$$NOW']]], ['session' => $tx]);
            abort_if($permit === null, 403);
            abort_if($this->access->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $userId], ['session' => $tx]) !== null, 409);
            $id = (string) Str::uuid();
            $seed = random_bytes(20);
            $secret = $cipher->seal($seed, 'synthetic.mfa.enrollment.v1:'.$id.':'.$userId.':'.$digest);
            $expires = new UTCDateTime((int) (string) $this->access->now() + 300000);
            $this->access->db()->selectCollection('auth_challenges')->insertOne([
                '_id' => $id, 'user_id' => $userId, 'purpose' => 'synthetic.mfa.enrollment.v1', 'token_digest' => new Binary(hash('sha256', $secret->getData(), true)),
                'encrypted_secret' => $secret, 'payload_key_id' => $cipher->keyId, 'attempts' => 0, 'created_at' => $this->access->now(), 'expires_at' => $expires, 'schema_version' => 1,
            ], ['session' => $tx]);
            $this->access->authority()->selectCollection('mfa_enrollments_v1')->insertOne([
                '_id' => $id, 'user_id' => $userId, 'session_digest' => $digest, 'epoch' => new Int64($context->securityEpoch), 'generation' => $permit['generation'],
                'payload_hash' => hash('sha256', $secret->getData()), 'state' => 'pending', 'attempts' => 0, 'expires_at' => $expires,
            ], ['session' => $tx]);
            $this->access->audit($context, 'mfa.enrollment.start', $id, $tx);

            return ['challengeId' => $id, 'provisioningUri' => 'otpauth://totp/Studentity%20Synthetic:'.rawurlencode($userId).'?secret='.Totp::base32($seed).'&issuer=Studentity%20Synthetic&algorithm=SHA1&digits=6&period=30'];
        });
    }

    public function confirm(string $userId, string $digest, string $id, #[\SensitiveParameter] string $code, callable $rotate): array
    {
        $this->limit($userId);
        $fence = $this->access->authority()->selectCollection('mfa_enrollments_v1')->findOneAndUpdate([
            '_id' => $id, 'user_id' => $userId, 'session_digest' => $digest, 'state' => 'pending', 'attempts' => ['$lt' => 5], '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
        ], ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_if($fence === null, 401);
        $row = $this->access->db()->selectCollection('auth_challenges')->findOne(['_id' => $id, 'user_id' => $userId, 'purpose' => 'synthetic.mfa.enrollment.v1', 'consumed_at' => ['$exists' => false]]);
        abort_unless($row && ($row['encrypted_secret'] ?? null) instanceof Binary && hash_equals($fence['payload_hash'], hash('sha256', $row['encrypted_secret']->getData())), 401);
        $cipher = $this->crypto->cipher();
        try {
            $seed = $cipher->open($row['encrypted_secret'], $row['payload_key_id'], 'synthetic.mfa.enrollment.v1:'.$id.':'.$userId.':'.$digest);
        } catch (\RuntimeException) {
            abort(401);
        }
        $step = Totp::match($seed, $code, $this->access->now()->toDateTime()->getTimestamp());
        abort_if($step === null, 401);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($userId, $digest, $id, $row, $fence, $step, $seed, $cipher, $rotate): array {
            $context = $this->access->current($userId, $digest, $tx);
            abort_unless(abs($step - intdiv($this->access->now()->toDateTime()->getTimestamp(), 30)) <= 1, 401);
            abort_unless($context->securityEpoch === (int) (string) $fence['epoch'], 401);
            $locked = $this->access->authority()->selectCollection('mfa_enrollments_v1')->updateOne([
                '_id' => $id, 'user_id' => $userId, 'session_digest' => $digest, 'state' => 'pending', 'payload_hash' => $fence['payload_hash'], '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            abort_unless($locked->getMatchedCount() === 1, 401);
            $local = $this->access->db()->selectCollection('auth_challenges')->updateOne([
                '_id' => $id, 'user_id' => $userId, 'encrypted_secret' => $row['encrypted_secret'], 'consumed_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['$set' => ['consumed_at' => $this->access->now()]], ['session' => $tx]);
            abort_unless($local->getMatchedCount() === 1, 401);
            $permit = $this->access->authority()->selectCollection('mfa_bootstrap_permits_v1')->updateOne([
                '_id' => $userId, 'generation' => $fence['generation'], 'state' => 'open', '$expr' => ['$gt' => ['$expires_at', '$$NOW']],
            ], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            abort_unless($permit->getMatchedCount() === 1, 401);
            $encrypted = $cipher->seal($seed, 'synthetic.mfa.credential.v1:'.$userId.':'.$id.':'.$fence['generation']);
            $this->access->db()->selectCollection('credentials')->insertOne([
                '_id' => $id, 'user_id' => $userId, 'credential_type' => 'totp', 'encrypted_secret' => $encrypted, 'payload_key_id' => $cipher->keyId,
                'mfa_generation' => $fence['generation'], 'created_at' => $this->access->now(), 'schema_version' => 1,
            ], ['session' => $tx]);
            $this->access->authority()->selectCollection('mfa_credentials_v1')->insertOne([
                '_id' => $userId, 'credential_id' => $id, 'generation' => $fence['generation'], 'secret_hash' => hash('sha256', $encrypted->getData()), 'last_step' => new Int64($step),
            ], ['session' => $tx]);
            $this->stepUp($context, $digest, $rotate, $id, $fence['generation'], $step, $tx);
            $this->access->audit($context, 'mfa.enrollment.confirm', $id, $tx);

            return ['authenticated' => true, 'mfaPending' => false];
        });
    }

    public function verify(string $userId, string $digest, #[\SensitiveParameter] string $code, callable $rotate, ?string $credentialId = null): array
    {
        $this->limit($userId);
        $pin = $this->access->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $userId]);
        $rows = $this->access->db()->selectCollection('credentials')->find(['user_id' => $userId, 'credential_type' => 'totp', 'invalidated_at' => ['$exists' => false]], ['limit' => 2])->toArray();
        abort_unless($pin && count($rows) === 1 && $rows[0]['_id'] === $pin['credential_id']
            && ($credentialId === null || $credentialId === $pin['credential_id']) && ($rows[0]['encrypted_secret'] ?? null) instanceof Binary
            && hash_equals($pin['secret_hash'], hash('sha256', $rows[0]['encrypted_secret']->getData())), 401);
        $row = $rows[0];
        $cipher = $this->crypto->cipher();
        try {
            $seed = $cipher->open($row['encrypted_secret'], $row['payload_key_id'], 'synthetic.mfa.credential.v1:'.$userId.':'.$pin['credential_id'].':'.$pin['generation']);
        } catch (\RuntimeException) {
            abort(401);
        }
        $step = Totp::match($seed, $code, $this->access->now()->toDateTime()->getTimestamp());
        abort_if($step === null || $step <= (int) (string) $pin['last_step'], 401);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($userId, $digest, $pin, $row, $step, $rotate): array {
            $context = $this->access->current($userId, $digest, $tx);
            abort_unless(abs($step - intdiv($this->access->now()->toDateTime()->getTimestamp(), 30)) <= 1, 401);
            $live = $this->access->db()->selectCollection('credentials')->updateOne([
                '_id' => $pin['credential_id'], 'user_id' => $userId, 'credential_type' => 'totp', 'encrypted_secret' => $row['encrypted_secret'], 'invalidated_at' => ['$exists' => false],
            ], ['$inc' => ['mfa_admission_revision' => 1]], ['session' => $tx]);
            abort_unless($live->getMatchedCount() === 1, 401);
            $advanced = $this->access->authority()->selectCollection('mfa_credentials_v1')->updateOne([
                '_id' => $userId, 'credential_id' => $pin['credential_id'], 'generation' => $pin['generation'], 'secret_hash' => $pin['secret_hash'], 'last_step' => ['$lt' => $step],
            ], ['$set' => ['last_step' => new Int64($step)]], ['session' => $tx]);
            abort_unless($advanced->getMatchedCount() === 1, 401);
            $this->stepUp($context, $digest, $rotate, $pin['credential_id'], $pin['generation'], $step, $tx);
            $this->access->audit($context, 'mfa.verify', $pin['credential_id'], $tx);

            return ['authenticated' => true, 'mfaPending' => false];
        });
    }

    private function stepUp(AuthorizationContext $context, string $old, callable $rotate, string $credential, int $generation, int $step, Session $tx): void
    {
        $now = $this->access->now();
        $this->access->db()->selectCollection('user_sessions')->updateOne(['user_id' => $context->userId, 'session_digest' => new Binary(hex2bin($old))], ['$set' => ['revoked_at' => $now]], ['session' => $tx]);
        $this->access->authority()->selectCollection('sessions')->updateOne(['_id' => $old, 'user' => $context->userId], ['$set' => ['revoked' => true]], ['session' => $tx]);
        $digest = $rotate();
        $now = $this->access->now();
        abort_unless(abs($step - intdiv($now->toDateTime()->getTimestamp(), 30)) <= 1, 401);
        (new SyntheticSessionIssuer($this->access->db()))->write($context, $digest, $tx, $now);
        $mfa = ['mfa_verified_at' => $now, 'mfa_credential_id' => $credential, 'mfa_generation' => $generation, 'mfa_step' => new Int64($step)];
        $this->access->db()->selectCollection('user_sessions')->updateOne(['session_digest' => new Binary(hex2bin($digest)), 'user_id' => $context->userId], ['$set' => $mfa], ['session' => $tx]);
        $this->access->authority()->selectCollection('sessions')->updateOne(['_id' => $digest, 'user' => $context->userId], ['$set' => $mfa], ['session' => $tx]);
    }
}
