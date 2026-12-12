<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Exception\Exception as MongoException;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\Session;
use MongoDB\Driver\WriteConcern;
use MongoDB\Operation\FindOneAndUpdate;

final class SyntheticAuthChallengeService
{
    public function __construct(private SyntheticAuthCrypto $crypto, private ?\Closure $beforeConsume = null) {}

    private function db(): Database
    {
        return app('db')->connection('mongodb')->getDatabase();
    }

    private function authority(): Database
    {
        return new Database($this->db()->getManager(), 'studentity_synthetic_m1_authority');
    }

    private function now(): UTCDateTime
    {
        return iterator_to_array($this->db()->command(['hello' => 1]), false)[0]['localTime'];
    }

    private function purpose(string $kind): string
    {
        if (! in_array($kind, ['login', 'reset'], true)) {
            throw new \LogicException('Unsupported authentication purpose.');
        }

        return 'synthetic.auth.'.$kind.'.v1';
    }

    private function live(string $id, string $purpose): array
    {
        return ['_id' => $id, 'purpose' => $purpose, 'consumed_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]];
    }

    private function fence(string $id, string $purpose, string $hash): array
    {
        return ['_id' => $id, 'purpose' => $purpose, 'payload_hash' => $hash, 'state' => 'pending', '$expr' => ['$gt' => ['$expires_at', '$$NOW']]];
    }

    public function start(string $email, string $kind): array
    {
        $purpose = $this->purpose($kind);
        $email = strtolower(trim($email));
        $id = (string) Str::uuid();
        $now = $this->now();
        $expires = new UTCDateTime((int) (string) $now + 300000);
        $secret = $kind === 'login' ? (string) random_int(100000, 999999) : $id.'.'.bin2hex(random_bytes(32));
        $cipher = $this->crypto->cipher();
        $session = $this->db()->getManager()->startSession();
        try {
            $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
            $emails = $this->db()->selectCollection('user_emails')->find(['email_normalized' => $email, 'is_current' => true, 'verified_at' => ['$exists' => true], 'retired_at' => ['$exists' => false]], ['session' => $session, 'limit' => 2])->toArray();
            $alias = count($emails) === 1 ? $emails[0] : null;
            $user = $alias ? $this->db()->selectCollection('users')->findOne(['_id' => $alias['user_id']], ['session' => $session]) : null;
            $context = $user && SyntheticAccountState::eligible($user, $kind === 'reset') ? (new SyntheticAccountState($this->db()))->context($user['_id'], $session) : null;
            if ($context) {
                $checkpoint = $this->authority()->selectCollection('accounts')->findOne(['_id' => $context->userId], ['session' => $session]);
                if (! SyntheticAccountState::emailSafe($this->db(), $context->userId, $session) || ! $checkpoint || (int) $checkpoint['epoch'] !== $context->securityEpoch || ! hash_equals($checkpoint['authorization'], $context->authorizationDigest()) || ! hash_equals($checkpoint['credential_fingerprint'] ?? '', SyntheticAccountState::credentialFingerprint($this->db(), $context->userId, $session))) {
                    $context = null; // Neutral inert start; never bless restored authorization.
                } else {
                    (new SyntheticAccountState($this->db()))->checkpoint($context, $session);
                }
            }
            $payload = ['userId' => $context?->userId, 'emailId' => $context ? $alias['_id'] : null, 'email' => $email, 'epoch' => $context?->securityEpoch, 'authorization' => $context?->authorizationDigest()];
            $wire = json_encode($payload, JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $wire);
            $row = ['_id' => $id, 'purpose' => $purpose, 'token_digest' => new Binary($this->crypto->digest($id, $purpose, $hash, $secret)),
                'protected_payload' => $cipher->seal($wire, 'synthetic.auth.payload.v1:'.$id.':'.$purpose.':'.$hash),
                'payload_key_id' => $cipher->keyId, 'payload_hash' => $hash, 'attempts' => 0,
                'created_at' => $now, 'expires_at' => $expires, 'schema_version' => 1,
                'runtime_namespace' => config('synthetic_m1.throttle_namespace', 'runtime')];
            $fence = ['_id' => $id, 'purpose' => $purpose, 'payload_hash' => $hash, 'state' => 'pending', 'attempts' => 0, 'expires_at' => $expires, 'created_at' => $now];
            if ($context) {
                $row['user_id'] = $context->userId;
                $fence['user_id'] = $context->userId;
            }
            $this->db()->selectCollection('auth_challenges')->insertOne($row, ['session' => $session]);
            $this->authority()->selectCollection('authentication_challenges_v1')->insertOne($fence, ['session' => $session]);
            $this->authority()->selectCollection('authentication_mailbox_v1')->insertOne([
                '_id' => $id, 'created_at' => $now,
                'ciphertext' => $cipher->seal(json_encode(['recipient' => $email, 'secret' => $secret, 'deliverable' => $context !== null], JSON_THROW_ON_ERROR), 'synthetic.auth.mail.v1:'.$id),
            ], ['session' => $session]);
            app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('authentication', $id), 'authentication.'.$kind.'.start', new AccessDecision(true, 'neutral_start', 202), (string) Str::uuid(), $session);
            $session->commitTransaction();
        } catch (\Throwable $error) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            }
            throw $error;
        } finally {
            $session->endSession();
        }

        return $kind === 'login'
            ? ['challengeId' => $id, 'expiresAt' => $expires->toDateTime()->format(DATE_ATOM), 'message' => 'If eligible, check your synthetic mailbox.']
            : ['accepted' => true];
    }

    private function consume(string $id, #[\SensitiveParameter] string $secret, string $kind, callable $mutation): array
    {
        $purpose = $this->purpose($kind);
        try {
            $row = $this->db()->selectCollection('auth_challenges')->findOne($this->live($id, $purpose));
            abort_if($row === null, 401);
            // Reserve one guess atomically BEFORE comparing a secret; parallel guesses share the budget.
            $filter = $this->fence($id, $purpose, $row['payload_hash']) + ['attempts' => ['$lt' => 5]];
            $ticket = $this->authority()->selectCollection('authentication_challenges_v1')->findOneAndUpdate($filter, ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
            abort_if($ticket === null, 401);
            $this->db()->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$max' => ['attempts' => $ticket['attempts']]]);
            abort_unless(hash_equals($row['token_digest']->getData(), $this->crypto->digest($id, $purpose, $row['payload_hash'], $secret)), 401);
            $cipher = $this->crypto->cipher();
            try {
                $wire = $cipher->open($row['protected_payload'], $row['payload_key_id'], 'synthetic.auth.payload.v1:'.$id.':'.$purpose.':'.$row['payload_hash']);
                abort_unless(hash_equals($row['payload_hash'], hash('sha256', $wire)), 401);
                $payload = json_decode($wire, true, 32, JSON_THROW_ON_ERROR);
            } catch (\RuntimeException|\JsonException) {
                abort(401);
            }
            abort_unless(is_string($payload['userId'] ?? null), 401);
            if ($this->beforeConsume) {
                ($this->beforeConsume)();
            }
            $session = $this->db()->getManager()->startSession();
            try {
                $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
                $consumed = $this->db()->selectCollection('auth_challenges')->updateOne($this->live($id, $purpose) + ['token_digest' => $row['token_digest'], 'payload_hash' => $row['payload_hash']], ['$set' => ['consumed_at' => $this->now()]], ['session' => $session]);
                abort_unless($consumed->getMatchedCount() === 1, 401);
                $consumed = $this->authority()->selectCollection('authentication_challenges_v1')->updateOne($this->fence($id, $purpose, $row['payload_hash']), ['$set' => ['state' => 'consumed', 'consumed_at' => $this->now()]], ['session' => $session]);
                abort_unless($consumed->getMatchedCount() === 1, 401);
                $state = new SyntheticAccountState($this->db());
                $context = $state->lock($payload['userId'], $payload['epoch'], $session);
                abort_unless(SyntheticAccountState::eligible(['kind' => $context->kind->value, 'account_state' => $context->accountState], $kind === 'reset')
                    && hash_equals($payload['authorization'], $context->authorizationDigest()), 401);
                $state->checkpoint($context, $session);
                $alias = $this->db()->selectCollection('user_emails')->updateOne([
                    '_id' => $payload['emailId'], 'user_id' => $context->userId, 'email_normalized' => $payload['email'],
                    'is_current' => true, 'verified_at' => ['$exists' => true], 'retired_at' => ['$exists' => false],
                ], ['$inc' => ['auth_admission_revision' => 1]], ['session' => $session]);
                abort_unless($alias->getMatchedCount() === 1, 401);
                $result = $mutation($context, $session);
                $session->commitTransaction();

                return $result;
            } catch (\Throwable $error) {
                if ($session->isInTransaction()) {
                    $session->abortTransaction();
                }
                throw $error;
            } finally {
                $session->endSession();
            }
        } catch (\Throwable $error) {
            app(SyntheticAuthenticationAudit::class)->record($this->db(), false, null);
            if ($error instanceof MongoException && in_array($error->getCode(), [11000, 112], true)) {
                abort(401);
            }
            throw $error;
        }
    }

    public function login(string $id, #[\SensitiveParameter] string $code, callable $establishSession): array
    {
        return $this->consume($id, $code, 'login', function (AuthorizationContext $context, Session $session) use ($establishSession): array {
            $digest = $establishSession($context->userId);
            (new SyntheticSessionIssuer($this->db()))->write($context, $digest, $session);

            return ['authenticated' => $context->kind->value === 'student', 'mfaPending' => $context->kind->value !== 'student'];
        });
    }

    public function reset(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $newPassword): array
    {
        abort_unless(preg_match('/\A([a-f0-9-]{36})\.[a-f0-9]{64}\z/D', $token, $parts), 401);
        abort_if(mb_strlen($newPassword) < 10 || strlen($newPassword) > 72 || str_contains($newPassword, chr(0)), 422);
        $hash = app('hash')->make($newPassword);

        return $this->consume($parts[1], $token, 'reset', function (AuthorizationContext $context, Session $session) use ($hash): array {
            $now = $this->now();
            $userId = $context->userId;
            $this->db()->selectCollection('credentials')->updateMany(['user_id' => $userId, 'credential_type' => 'password', 'invalidated_at' => ['$exists' => false]], ['$set' => ['invalidated_at' => $now]], ['session' => $session]);
            $this->db()->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $userId, 'credential_type' => 'password', 'secret_hash' => $hash, 'created_at' => $now, 'schema_version' => 1], ['session' => $session]);
            $this->db()->selectCollection('users')->updateOne(['_id' => $userId, 'security_epoch' => $context->securityEpoch], ['$set' => ['security_epoch' => new Int64($context->securityEpoch + 1), 'updated_at' => $now]], ['session' => $session]);
            $next = (new SyntheticAccountState($this->db()))->context($userId, $session);
            $advanced = $this->authority()->selectCollection('accounts')->updateOne(['_id' => $userId, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest()], ['$set' => ['epoch' => $next->securityEpoch, 'authorization' => $next->authorizationDigest(), 'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($this->db(), $userId, $session)]], ['session' => $session]);
            abort_unless($advanced->getMatchedCount() === 1, 401);
            $this->db()->selectCollection('user_sessions')->updateMany(['user_id' => $userId, 'revoked_at' => ['$exists' => false]], ['$set' => ['revoked_at' => $now]], ['session' => $session]);
            $this->authority()->selectCollection('sessions')->updateMany(['user' => $userId], ['$set' => ['revoked' => true]], ['session' => $session]);
            $purposes = ['$in' => [$this->purpose('login'), $this->purpose('reset')]];
            $this->db()->selectCollection('auth_challenges')->updateMany(['user_id' => $userId, 'purpose' => $purposes, 'consumed_at' => ['$exists' => false]], ['$set' => ['consumed_at' => $now]], ['session' => $session]);
            $this->authority()->selectCollection('authentication_challenges_v1')->updateMany(['user_id' => $userId, 'purpose' => $purposes, 'state' => 'pending'], ['$set' => ['state' => 'consumed', 'consumed_at' => $now]], ['session' => $session]);
            app(AccessDecisionAuditRecorder::class)->record($context, new ResourceScope('account', $userId), 'authentication.password_reset', new AccessDecision(true, 'password_reset', 200), (string) Str::uuid(), $session);

            return ['accepted' => true];
        });
    }
}
