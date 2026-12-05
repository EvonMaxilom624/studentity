<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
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

    public function run(callable $action): mixed
    {
        $session = $this->db()->getManager()->startSession();
        try {
            $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
            $result = $action($session);
            $session->commitTransaction();

            return $result;
        } catch (\Throwable $error) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            }
            if ($error instanceof Exception && in_array($error->getCode(), [11000, 112], true)) {
                abort(409);
            }
            throw $error;
        } finally {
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
