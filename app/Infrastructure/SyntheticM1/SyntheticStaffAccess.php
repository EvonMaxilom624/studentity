<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Exception\Exception;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\Session;
use MongoDB\Driver\WriteConcern;

final class SyntheticStaffAccess
{
    public function __construct(private ?\Closure $clock = null) {}

    public function db(): Database
    {
        return app('db')->connection('mongodb')->getDatabase();
    }

    public function authority(): Database
    {
        return new Database($this->db()->getManager(), 'studentity_synthetic_m1_authority');
    }

    public function now(): UTCDateTime
    {
        return $this->clock ? ($this->clock)() : iterator_to_array($this->db()->command(['hello' => 1]), false)[0]['localTime'];
    }

    /** Existing mutations retain their original, non-replayed transaction behavior. */
    public function run(callable $action): mixed
    {
        return $this->transaction($action, false)[0];
    }

    /** Immutable notice pins and unique acknowledgments; never replay the write body. */
    public function runNoticeAcknowledgment(callable $action): mixed
    {
        return $this->transaction($action, true)[0];
    }

    /** A recovered audit commit does not authorize disclosure of a cached read DTO. */
    public function runIdentityRead(callable $action): mixed
    {
        [$result, $recovered] = $this->transaction($action, true);

        // One fresh read rechecks current authority and produces its own audit.
        // No recursive recovery: an uncertain refresh is returned as HTTP503.
        return $recovered ? $this->transaction($action, false, true)[0] : $result;
    }

    /** @return array{mixed, bool} */
    private function transaction(callable $action, bool $recoverCommit, bool $freshRead = false): array
    {
        $manager = $this->db()->getManager();
        $session = $manager->startSession();
        $observation = $recoverCommit || $freshRead ? new SyntheticCommitObservation($session) : null;
        if ($observation !== null) {
            $manager->addSubscriber($observation);
        }
        try {
            $options = ['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)];
            if ($recoverCommit || $freshRead) {
                $options['maxCommitTimeMS'] = 1500;
            }
            $session->startTransaction($options);
            $result = $action($session);
            $recovered = false;
            $attempts = $recoverCommit ? 3 : 1;
            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                try {
                    $session->commitTransaction();

                    if ($freshRead && $observation->failed) {
                        throw new SecurityStateUnavailable('Fresh identity read encountered commit recovery.');
                    }

                    return [$result, $recovered || ($observation?->failed ?? false)];
                } catch (Exception $error) {
                    if (! $error->hasErrorLabel('UnknownTransactionCommitResult') || $attempt === $attempts) {
                        throw $error;
                    }
                    // The driver may retry internally too. Retain this session
                    // and transaction identity; never rerun an uncertain mutation.
                    $recovered = true;
                }
            }
            throw new \LogicException('Commit attempt bound exhausted.');
        } catch (\Throwable $error) {
            $uncertain = $error instanceof Exception && $error->hasErrorLabel('UnknownTransactionCommitResult');
            if ($session->isInTransaction() && ! $uncertain) {
                $session->abortTransaction();
            }
            if (! $uncertain && $error instanceof Exception && in_array($error->getCode(), [11000, 112], true)) {
                abort(409);
            }
            // Preserve unknown-commit labels for the closed HTTP problem mapping.
            // Missing visible writes are not proof that this transaction aborted.
            throw $error;
        } finally {
            if ($observation !== null) {
                $manager->removeSubscriber($observation);
            }
            $session->endSession();
        }
    }

    public function current(string $userId, string $digest, Session $transaction, bool $freshMfa = false): AuthorizationContext
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $digest), 401);
        $local = $this->db()->selectCollection('user_sessions')->findOne([
            'user_id' => $userId, 'session_digest' => new Binary(hex2bin($digest)), 'revoked_at' => ['$exists' => false],
            '$expr' => ['$and' => [['$gt' => ['$expires_at', '$$NOW']], ['$lte' => ['$created_at', '$$NOW']]]],
        ], ['session' => $transaction]);
        abort_if($local === null, 401);
        $state = new SyntheticAccountState($this->db());
        $context = $state->lock($userId, (int) (string) $local['security_epoch'], $transaction);
        abort_unless($context->accountState === 'active' && in_array($context->kind->value, ['coordinator', 'system_admin'], true), 403);
        $state->checkpoint($context, $transaction);
        $anchor = $this->authority()->selectCollection('sessions')->findOne([
            '_id' => $digest, 'user' => $userId, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(), 'revoked' => false,
            '$expr' => ['$gt' => ['$expires', '$$NOW']],
        ], ['session' => $transaction]);
        abort_if($anchor === null, 401);
        if ($freshMfa) {
            abort_unless(SyntheticMfaTrust::valid($this->db(), $userId, $local, $anchor, $transaction), 403);
            $age = $this->now()->toDateTime()->getTimestamp() - $local['mfa_verified_at']->toDateTime()->getTimestamp();
            abort_unless($age >= 0 && $age <= 300, 403);
        }

        // Fence the exact sessions against concurrent logout/revocation, not only
        // the account. Re-reading within a snapshot cannot observe later revokes.
        $localFilter = ['_id' => $local['_id'], 'user_id' => $userId,
            'session_digest' => new Binary(hex2bin($digest)), 'security_epoch' => $context->securityEpoch,
            'revoked_at' => ['$exists' => false], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]];
        $authorityFilter = ['_id' => $digest, 'user' => $userId, 'epoch' => $context->securityEpoch,
            'authorization' => $context->authorizationDigest(), 'revoked' => false,
            '$expr' => ['$gt' => ['$expires', '$$NOW']]];
        $localLock = $this->db()->selectCollection('user_sessions')->updateOne($localFilter,
            ['$inc' => ['auth_admission_revision' => 1]], ['session' => $transaction]);
        $authorityLock = $this->authority()->selectCollection('sessions')->updateOne($authorityFilter,
            ['$inc' => ['auth_admission_revision' => 1]], ['session' => $transaction]);
        abort_unless($localLock->getMatchedCount() === 1 && $authorityLock->getMatchedCount() === 1, 401);

        return $context;
    }

    public function admin(string $userId, string $digest, string $ability, Session $transaction): AuthorizationContext
    {
        $context = $this->current($userId, $digest, $transaction, true);
        abort_unless($context->kind->value === 'system_admin', 403);
        $allowed = false;
        foreach ($context->grants as $grant) {
            if ($grant->role->value === 'system_admin' && $grant->programId === null && ($grant->permissions[$ability] ?? false) === true) {
                $allowed = true;
            }
        }
        abort_unless($allowed, 403);

        return $context;
    }

    public function audit(AuthorizationContext $context, string $ability, string $target, Session $session): void
    {
        app(AccessDecisionAuditRecorder::class)->record($context, new ResourceScope('account', $target), $ability, new AccessDecision(true, 'accepted', 200), (string) Str::uuid(), $session);
    }
}
