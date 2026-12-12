<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AccessDecisionService;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\MongoAuthorizationRepository;
use MongoDB\BSON\Binary;
use MongoDB\Driver\Session;

/** Current self-owned student admission, serialized with account and session revocation. */
final class SyntheticSelfAccess
{
    public function __construct(private SyntheticStaffAccess $access) {}

    public function current(string $user, string $digest, Session $tx): mixed
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $digest), 401);
        $context = app(MongoAuthorizationRepository::class)->context($user, $digest);
        abort_if(! $context, 401);
        abort_unless($context->kind->value === 'student', 403);
        $decision = app(AccessDecisionService::class)->decide($context, new ResourceScope('account', $user, null, $user), 'account.read', $this->access->now()->toDateTime()->getTimestamp());
        abort_unless($decision->allowed, $decision->status);
        $state = new SyntheticAccountState($this->access->db());
        $locked = $state->lock($user, $context->securityEpoch, $tx);
        abort_unless(hash_equals($context->authorizationDigest(), $locked->authorizationDigest()), 401);
        $state->checkpoint($locked, $tx);
        $local = $this->access->db()->selectCollection('user_sessions')->updateOne([
            'user_id' => $user, 'session_digest' => new Binary(hex2bin($digest)), 'security_epoch' => $context->securityEpoch, 'revoked_at' => ['$exists' => false],
            '$expr' => ['$and' => [['$gt' => ['$expires_at', '$$NOW']], ['$lte' => ['$created_at', '$$NOW']]]],
        ], ['$inc' => ['auth_admission_revision' => 1]], ['session' => $tx]);
        $anchor = $this->access->authority()->selectCollection('sessions')->updateOne([
            '_id' => $digest, 'user' => $user, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(), 'revoked' => false, '$expr' => ['$gt' => ['$expires', '$$NOW']],
        ], ['$inc' => ['auth_admission_revision' => 1]], ['session' => $tx]);
        abort_unless($local->getMatchedCount() === 1 && $anchor->getMatchedCount() === 1, 401);

        return $context;
    }
}
