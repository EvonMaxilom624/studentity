<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\AuthorizationContext;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\Session;
use MongoDB\Driver\WriteConcern;

final class SyntheticSessionIssuer
{
    public function __construct(private Database $database) {}

    public function write(AuthorizationContext $context, string $digest, Session $session, ?UTCDateTime $at = null): void
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/D', $digest)) {
            throw new \LogicException('Invalid session digest.');
        }
        (new SyntheticAccountState($this->database))->checkpoint($context, $session);
        $now = $at ?? new UTCDateTime;
        $expires = new UTCDateTime((int) (string) $now + 600000);
        $this->database->selectCollection('user_sessions')->insertOne([
            '_id' => (string) Str::uuid(), 'user_id' => $context->userId, 'session_digest' => new Binary(hex2bin($digest)),
            'security_epoch' => new Int64($context->securityEpoch), 'created_at' => $now, 'expires_at' => $expires, 'schema_version' => 1,
        ], ['session' => $session]);
        (new Database($this->database->getManager(), 'studentity_synthetic_m1_authority'))->selectCollection('sessions')->insertOne([
            '_id' => $digest, 'user' => $context->userId, 'epoch' => $context->securityEpoch,
            'authorization' => $context->authorizationDigest(), 'expires' => $expires, 'revoked' => false,
        ], ['session' => $session]);
        app(SyntheticAuthenticationAudit::class)->record($this->database, true, $context->userId, $session);
    }

    public function issue(string $userId, int $epoch, string $digest): void
    {
        $session = $this->database->getManager()->startSession();
        try {
            $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
            $state = new SyntheticAccountState($this->database);
            $context = $state->lock($userId, $epoch, $session);
            abort_unless(SyntheticAccountState::eligible(['kind' => $context->kind->value, 'account_state' => $context->accountState]), 401);
            $this->write($context, $digest, $session);
            $session->commitTransaction();
        } catch (\Throwable $error) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            }
            throw $error;
        } finally {
            $session->endSession();
        }
    }
}
