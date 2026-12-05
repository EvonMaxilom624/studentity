<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\SelfUserProfile;
use App\Domain\Identifiers\SystemIdIssuer;
use App\Domain\Registration\RegistrationPayload;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Http\Identity\RegistrationApiInput;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Exception\Exception;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\ReadPreference;
use MongoDB\Driver\WriteConcern;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Explicit synthetic composition. No existing registration receipt protocol or stored intent is rewritten. */
final class SyntheticRegistrationService
{
    public function __construct(private SyntheticRegistrationCrypto $crypto, private SystemIdIssuer $issuer, private ?\Closure $beforeConsume = null) {}

    private function database(): Database
    {
        return app('db')->connection('mongodb')->getDatabase();
    }

    private function authority(): Database
    {
        return new Database($this->database()->getManager(), config('synthetic_m1.authority'));
    }

    private function now(): UTCDateTime
    {
        $hello = iterator_to_array($this->database()->command(['hello' => 1]), false)[0];
        if (! (($hello['localTime'] ?? null) instanceof UTCDateTime)) {
            throw new SecurityStateUnavailable('Synthetic server clock unavailable.');
        }

        return $hello['localTime'];
    }

    private function academic(): array
    {
        $pin = $this->authority()->selectCollection('academic_catalogue')->findOne(['_id' => config('synthetic_m1.notice_namespace', 'runtime')]);
        abort_if($pin === null, 503);
        $data = json_decode(json_encode($pin, JSON_THROW_ON_ERROR), true);
        abort_unless(is_array($data['programDepartments'] ?? null) && is_array($data['yearLevels'] ?? null), 503);

        return $data;
    }

    private function pending(string $id): array
    {
        return ['_id' => $id, 'purpose' => 'synthetic.registration.email.v1', 'consumed_at' => ['$exists' => false],
            '$expr' => ['$and' => [['$gt' => ['$expires_at', '$$NOW']], ['$lt' => ['$attempts', 5]]]]];
    }

    public function start(#[\SensitiveParameter] array $input): array
    {
        $map = $this->academic();
        $dto = RegistrationApiInput::fromArray($input, $map['programDepartments'], $map['yearLevels']);
        abort_unless(str_ends_with(strtolower($input['email']), '@example.invalid'), 422);
        $notices = SyntheticNoticeVersions::resolve($this->database(), $this->authority(), $input['termsVersion'], $input['noticeVersion']);
        $now = $this->now();
        $id = (string) Str::uuid();
        $payload = $dto->toPayload($id, $notices['terms'], $notices['privacy_notice'], app('hash'), $now->toDateTimeImmutable());
        $cipher = $this->crypto->cipher();
        $verifier = $this->crypto->verifier();
        $code = (string) random_int(100000, 999999);
        $expires = new UTCDateTime((int) (string) $now + 300000);
        $row = ['_id' => $id, 'purpose' => 'synthetic.registration.email.v1', 'token_digest' => new Binary($verifier->digest($id, $payload->intent, 'registration', $code)),
            'attempts' => 0, 'created_at' => $now, 'expires_at' => $expires, 'schema_version' => 1,
            'intent_fingerprint' => $payload->intent->fingerprint(), 'payload_hash' => $payload->hash(), 'payload_key_id' => $cipher->keyId,
            'registration_payload' => $cipher->seal($payload->wire(), 'synthetic.registration.payload.v1:'.$id.':'.$payload->hash())];
        $mail = ['_id' => $id, 'created_at' => $now, 'ciphertext' => $cipher->seal(json_encode(['recipient' => $payload->intent->recipient(), 'oneTimeCode' => $code], JSON_THROW_ON_ERROR), 'synthetic.registration.mailbox.v1:'.$id)];
        $session = $this->database()->getManager()->startSession();
        try {
            $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY)]);
            $this->database()->selectCollection('auth_challenges')->insertOne($row, ['session' => $session]);
            $this->authority()->selectCollection('registration_mailbox_v1')->insertOne($mail, ['session' => $session]);
            app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('registration', $id), 'registration.start', new AccessDecision(true, 'challenge_started', 200), (string) Str::uuid(), $session);
            $session->commitTransaction();
        } catch (\Throwable $error) {
            if ($session->isInTransaction()) {
                $session->abortTransaction();
            } throw $error;
        } finally {
            $session->endSession();
        }

        return ['challengeId' => $id, 'expiresAt' => $expires->toDateTime()->format(DATE_ATOM), 'message' => 'Check the synthetic mailbox for your verification code.'];
    }

    public function verify(string $id, #[\SensitiveParameter] string $code): array
    {
        try {
            return $this->complete($id, $code);
        } catch (\Throwable $error) {
            try {
                $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
                app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('registration', $id), 'registration.verify', new AccessDecision(false, 'verification_rejected', $status), (string) Str::uuid());
            } catch (\Throwable $auditError) {
                Log::warning('Synthetic registration rejection audit unavailable.', ['exception_type' => $auditError::class]);
            }
            throw $error;
        }
    }

    private function complete(string $id, #[\SensitiveParameter] string $code): array
    {
        $db = $this->database();
        $row = $db->selectCollection('auth_challenges')->findOne($this->pending($id));
        abort_if($row === null, 409);
        $cipher = $this->crypto->cipher();
        try {
            $payload = RegistrationPayload::fromJson($cipher->open($row['registration_payload'], $row['payload_key_id'], 'synthetic.registration.payload.v1:'.$id.':'.$row['payload_hash']));
        } catch (\Throwable) {
            abort(409);
        }
        abort_unless($payload->intent->id() === $id && hash_equals($payload->hash(), $row['payload_hash']) && hash_equals($payload->intent->fingerprint(), $row['intent_fingerprint']), 409);
        $digest = $this->crypto->verifier()->digest($id, $payload->intent, 'registration', $code);
        if (! hash_equals($row['token_digest']->getData(), $digest)) {
            $db->selectCollection('auth_challenges')->updateOne($this->pending($id), ['$inc' => ['attempts' => 1]]);
            abort(409);
        }
        $data = $payload->fields()['intent'];
        $map = $this->academic();
        abort_unless(($map['programDepartments'][$data['programId']] ?? null) === $data['departmentId'] && in_array((int) $data['yearLevel'], $map['yearLevels'], true), 409);
        $notices = SyntheticNoticeVersions::resolve($db, $this->authority(), $data['termsVersion'], $data['noticeVersion']);
        abort_unless(hash_equals($data['termsHash'], bin2hex($notices['terms']['content_hash']->getData())) && hash_equals($data['noticeHash'], bin2hex($notices['privacy_notice']['content_hash']->getData())), 409);
        $allocation = $this->issuer->reserve($id, $payload->intent->fingerprint());
        abort_unless($allocation->state === 'reserved' && $allocation->operationId === $id && hash_equals($allocation->intentFingerprint, $payload->intent->fingerprint()), 409);
        if ($this->beforeConsume !== null) {
            ($this->beforeConsume)();
        }
        $ledger = new SyntheticSystemIdIssuer($db);
        $now = $this->now();
        $session = $db->getManager()->startSession();
        try {
            $session->startTransaction(['readConcern' => new ReadConcern(ReadConcern::SNAPSHOT), 'writeConcern' => new WriteConcern(WriteConcern::MAJORITY), 'readPreference' => new ReadPreference(ReadPreference::PRIMARY)]);
            $filter = $this->pending($id) + ['token_digest' => new Binary($digest), 'intent_fingerprint' => $payload->intent->fingerprint()];
            $consumed = $db->selectCollection('auth_challenges')->updateOne($filter, ['$set' => ['consumed_at' => $now]], ['session' => $session]);
            abort_unless($consumed->getMatchedCount() === 1, 409);
            // Serialize against authority publication in this same-server simulation.
            // A changed pin causes rollback of consumption rather than admitting stale metadata.
            foreach ($notices as $kind => $notice) {
                $locked = $this->authority()->selectCollection('notices')->updateOne([
                    '_id' => config('synthetic_m1.notice_namespace', 'runtime').':'.$kind,
                    'version_id' => $notice['_id'], 'content_hash' => bin2hex($notice['content_hash']->getData()),
                ], ['$inc' => ['admission_revision' => 1]], ['session' => $session]);
                abort_unless($locked->getMatchedCount() === 1, 409);
            }
            $academic = $this->authority()->selectCollection('academic_catalogue')->updateOne([
                '_id' => config('synthetic_m1.notice_namespace', 'runtime'),
                'programDepartments.'.$data['programId'] => $data['departmentId'], 'yearLevels' => (int) $data['yearLevel'],
            ], ['$inc' => ['admission_revision' => 1]], ['session' => $session]);
            abort_unless($academic->getMatchedCount() === 1, 409);

            $db->selectCollection('users')->insertOne(['_id' => $id, 'kind' => 'student', 'account_state' => 'provisional', 'security_epoch' => new Int64(0),
                'system_id' => $allocation->systemId, 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1, 'academic_identity_verified' => false,
                'provisional_academic' => (object) ['program_id' => $data['programId'], 'department_id' => $data['departmentId'], 'year_level' => (int) $data['yearLevel'], 'classification' => $data['classification']]], ['session' => $session]);
            $db->selectCollection('user_emails')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'email' => $data['email'], 'email_normalized' => $data['email'],
                'verified_at' => $now, 'is_current' => true, 'is_primary' => true, 'created_at' => $now, 'schema_version' => 1], ['session' => $session]);
            if ($data['passwordHash'] !== null) {
                $db->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'credential_type' => 'password', 'secret_hash' => $data['passwordHash'], 'created_at' => $now, 'schema_version' => 1], ['session' => $session]);
            }
            // Default student self-service only. No staff role, academic verification or clearance is granted.
            $db->selectCollection('role_grants')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'role_name' => 'student', 'permission_set' => (object) [
                'account.read' => true, 'account.security' => true, 'account.reactivation' => true, 'history.read' => true, 'questionnaire.edit' => true,
            ], 'is_active' => true, 'granted_at' => $now, 'schema_version' => 1], ['session' => $session]);
            foreach ($notices as $notice) {
                $db->selectCollection('notice_acknowledgments')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'notice_version_id' => $notice['_id'],
                    'acknowledged_at' => new UTCDateTime(new \DateTimeImmutable($payload->fields()['acknowledged_at'])), 'evidence_digest' => new Binary(hex2bin($payload->intent->noticeBundleFingerprint())), 'schema_version' => 1], ['session' => $session]);
            }
            $accountState = new SyntheticAccountState($db);
            $accountState->bootstrap($accountState->context($id, $session), $session);
            $ledger->issued($allocation, $session);
            app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('registration', $id), 'registration.verify', new AccessDecision(true, 'provisioned', 200), (string) Str::uuid(), $session);
            $session->commitTransaction();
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

        return (new SelfUserProfile($id, $allocation->systemId, 'provisional', ['student'], 'student'))->toOpenApi();
    }
}
