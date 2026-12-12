<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\Collection;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\ReadPreference;
use MongoDB\Driver\Session;
use MongoDB\Driver\WriteConcern;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Immutable positive commit evidence. Absence never proves rollback or permits replay. */
final class SyntheticRecoveryCompletionReceipts
{
    public function __construct(private SyntheticStaffAccess $access) {}

    public function assertUncompleted(string $operation, string $case, Session $tx): void
    {
        abort_if($this->collection()->findOne(['case_id' => $case, 'operation' => $operation], ['session' => $tx]), 409);
    }

    public function record(string $operation, string $case, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $command, Session $tx): void
    {
        $this->collection(); // Admit synthetic namespace before any other database access.
        [$key, $keyId, $mac] = $this->binding($operation, $case, $token, $command);
        [$local, $pin, $user] = $this->closedCase($operation, $case, $tx);
        $sources = [];
        foreach ($this->sourceRows($operation, $case, $pin, $tx) as [$collection, $row]) {
            $sources[] = ['collection' => $collection, 'id' => $row['_id'], 'digest' => $this->sourceHash($row)];
        }
        $row = ['_id' => hash('sha256', 'synthetic.recovery.receipt.v1:'.$operation.':'.$case),
            'operation' => $operation, 'case_id' => $case, 'user_id' => $user,
            'command_mac' => $mac, 'key_id' => $keyId,
            'case_hash' => SyntheticIdentityRegistry::hash($local), 'pin_hash' => SyntheticIdentityRegistry::hash($pin),
            'post_state' => $this->postState($operation, $pin, $user, $tx), 'sources' => $sources,
            'created_at' => $this->access->now(), 'proof_expires_at' => $operation === 'lost_email' ? $pin['expires_at'] : $this->authorityRow('privileged_intakes_v1', $case, $tx)['expires_at'],
            'schema_version' => 1];
        $row['seal'] = hash_hmac('sha256', SyntheticIdentityRegistry::hash($row), $key);
        $this->collection()->insertOne($row, ['session' => $tx]);
    }

    /** @return array{outcome:string,retryable:bool} */
    public function reconcile(string $operation, string $case, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $command): array
    {
        $this->collection(); // Admit synthetic namespace before any other database access.
        [$key, $keyId, $mac] = $this->binding($operation, $case, $token, $command);
        $tx = $this->access->db()->getManager()->startSession();
        try {
            $tx->startTransaction(['readConcern' => new ReadConcern('snapshot'), 'readPreference' => new ReadPreference(ReadPreference::PRIMARY), 'writeConcern' => new WriteConcern('majority')]);
            $row = $this->collection()->findOne(['case_id' => $case, 'operation' => $operation], ['session' => $tx]);
            $result = ['outcome' => 'unknown', 'retryable' => false];
            if (! $row) {
                $this->authenticateUnconfirmed($operation, $case, $token, $tx);
            } else {
                $copy = (array) $row;
                $seal = $copy['seal'];
                unset($copy['seal']);
                if (! hash_equals($keyId, $row['key_id']) || ! hash_equals($seal, hash_hmac('sha256', SyntheticIdentityRegistry::hash($copy), $key))) {
                    throw new SecurityStateUnavailable('Recovery receipt cannot be verified.');
                }
                abort_unless(hash_equals($row['command_mac'], $mac), 401);
                abort_unless((int) (string) $row['proof_expires_at'] > (int) (string) $this->access->now(), 401);
                try {
                    [$local, $pin, $user] = $this->closedCase($operation, $case, $tx);
                    $valid = $user === $row['user_id']
                        && hash_equals($row['case_hash'], SyntheticIdentityRegistry::hash($local))
                        && hash_equals($row['pin_hash'], SyntheticIdentityRegistry::hash($pin))
                        && hash_equals($row['post_state'], $this->postState($operation, $pin, $user, $tx));
                    $sources = $this->sourceRows($operation, $case, $pin, $tx);
                    $actual = [];
                    foreach ($sources as [$collection, $source]) {
                        $actual[] = ['collection' => $collection, 'id' => $source['_id'], 'digest' => $this->sourceHash($source)];
                    }
                    if ($valid && SyntheticIdentityRegistry::hash($actual) === SyntheticIdentityRegistry::hash($row['sources'])) {
                        $result['outcome'] = 'committed';
                    }
                } catch (SecurityStateUnavailable|HttpExceptionInterface) {
                    // A restored/missing/revoked source is not current positive evidence.
                }
            }
            $tx->commitTransaction();

            return $result;
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }
            $tx->endSession();
        }
    }

    private function collection(): Collection
    {
        if (! config('synthetic_m1.enabled') || ! app()->environment('local', 'testing') || $this->access->db()->getDatabaseName() !== 'studentity_synthetic_m1_security') {
            throw new SecurityStateUnavailable('Synthetic receipt namespace required.');
        }

        return $this->access->authority()->selectCollection('recovery_completion_receipts_v1');
    }

    private function binding(string $operation, string $case, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $command): array
    {
        abort_unless(in_array($operation, ['lost_email', 'privileged'], true) && Str::isUuid($case), 422);
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $token), 401);
        abort_if($operation === 'lost_email' ? (mb_strlen($command) < 10 || strlen($command) > 72 || str_contains($command, chr(0))) : ! preg_match('/\A[0-9]{6}\z/D', $command), 422);
        $encoded = config('synthetic_m1.'.($operation === 'lost_email' ? 'authentication_key' : 'mfa_key'));
        $raw = is_string($encoded) && str_starts_with($encoded, 'base64:') ? base64_decode(substr($encoded, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new SecurityStateUnavailable('Dedicated synthetic receipt key required.');
        }
        $key = hash_hmac('sha256', 'synthetic.recovery.receipt.key.v1:'.$operation, $raw, true);
        $mac = hash_hmac('sha256', json_encode([$operation, $case, $token, hash('sha256', $command)], JSON_THROW_ON_ERROR), $key);

        return [$key, hash('sha256', $key), $mac];
    }

    private function closedCase(string $operation, string $case, Session $tx): array
    {
        $pin = $this->authorityRow($operation === 'lost_email' ? 'lost_email_recoveries_v1' : 'privileged_recoveries_v1', $case, $tx);
        $local = $this->access->db()->selectCollection('recovery_cases')->findOne(['_id' => $case], ['session' => $tx]);
        if (! $local || $local['status'] !== 'closed' || $pin['state'] !== 'closed'
            || ! hash_equals($pin['local_hash'], SyntheticIdentityRegistry::hash($local))
            || ($operation === 'lost_email' && (($pin['phase'] ?? null) !== 'consumed' || $pin['user_id'] !== $local['target_user_id']))) {
            throw new SecurityStateUnavailable('Recovery completion state differs.');
        }

        return [$local, $pin, $local['target_user_id']];
    }

    private function authorityRow(string $collection, string $id, Session $tx, ?string $owner = null): mixed
    {
        $filter = ['_id' => $id];
        if ($owner !== null) {
            $filter[$collection === 'sessions' ? 'user' : 'student_id'] = $owner;
        }
        $row = $this->access->authority()->selectCollection($collection)->findOne($filter, ['session' => $tx]);
        if (! $row) {
            throw new SecurityStateUnavailable('Recovery source unavailable.');
        }

        return $row;
    }

    private function sourceHash(mixed $row): string
    {
        $copy = (array) $row;
        unset($copy['usage_revision'], $copy['auth_admission_revision']);

        return SyntheticIdentityRegistry::hash($copy);
    }

    private function sourceRows(string $operation, string $case, mixed $pin, Session $tx): array
    {
        $refs = [];
        if ($operation === 'lost_email') {
            foreach ($pin['refs'] as $ref) {
                $refs[] = ['identity_evidence_v1', $ref];
            }
            $refs[] = ['accounts', $pin['admin_id']];
            $refs[] = ['sessions', $pin['admin_session']];
        } else {
            $intake = $this->authorityRow('privileged_intakes_v1', $case, $tx);
            $refs[] = ['privileged_intakes_v1', $case];
            foreach ($intake['evidence_refs'] as $ref) {
                $refs[] = ['privileged_evidence_v1', $ref];
            }
            foreach ($pin['approvals'] as $approval) {
                $assertion = $this->authorityRow('custodian_assertions_v1', $approval['assertion'], $tx);
                $refs[] = ['custodian_assertions_v1', $approval['assertion']];
                $refs[] = ['custodian_appointments_v1', $assertion['appointment_ref']];
            }
        }
        $rows = [];
        foreach ($refs as [$collection, $id]) {
            $row = $this->authorityRow($collection, $id, $tx, match ($collection) {
                'sessions' => $pin['admin_id'], 'identity_evidence_v1' => $pin['user_id'], default => null
            });
            $expires = $row['expires_at'] ?? $row['expires'] ?? null;
            if ((isset($row['authorized']) && $row['authorized'] !== true) || ($row['revoked'] ?? false)
                || ($expires !== null && (int) (string) $expires <= (int) (string) $this->access->now())) {
                throw new SecurityStateUnavailable('Recovery source no longer current.');
            }
            $rows[] = [$collection, $row];
        }

        return $rows;
    }

    private function accountState(string $user, Session $tx, bool $mfa): string
    {
        $context = (new SyntheticAccountState($this->access->db()))->context($user, $tx);
        $checkpoint = $this->authorityRow('accounts', $user, $tx);
        $credentials = SyntheticAccountState::credentialFingerprint($this->access->db(), $user, $tx);
        $emails = SyntheticRecoveryService::emails($this->access->db(), $user, $tx);
        if ((int) $checkpoint['epoch'] !== $context->securityEpoch || ! hash_equals($checkpoint['authorization'], $context->authorizationDigest())
            || ! hash_equals($checkpoint['credential_fingerprint'], $credentials)
            || (isset($checkpoint['email_fingerprint']) && ! hash_equals($checkpoint['email_fingerprint'], $emails))) {
            throw new SecurityStateUnavailable('Recovery account checkpoint differs.');
        }
        $mfaProof = null;
        if ($mfa) {
            $pin = $this->authorityRow('mfa_credentials_v1', $user, $tx);
            $local = $this->access->db()->selectCollection('credentials')->findOne(['_id' => $pin['credential_id'], 'user_id' => $user, 'credential_type' => 'totp', 'mfa_generation' => $pin['generation'], 'invalidated_at' => ['$exists' => false]], ['session' => $tx]);
            if (! $local || ! hash_equals($pin['secret_hash'], hash('sha256', $local['encrypted_secret']->getData()))) {
                throw new SecurityStateUnavailable('Recovery MFA checkpoint differs.');
            }
            $mfaProof = [$pin['credential_id'], $pin['generation'], $pin['secret_hash']];
        }

        return SyntheticIdentityRegistry::hash([$context->authorizationDigest(), $credentials, $emails, $mfaProof]);
    }

    private function postState(string $operation, mixed $pin, string $user, Session $tx): string
    {
        $identity = null;
        $adminSession = null;
        if ($operation === 'lost_email') {
            // Read-only validation; current()/admin() acquire write fences.
            $identity = app(SyntheticIdentityRegistry::class)->subject($user, $tx);
            $adminSession = $this->access->db()->selectCollection('user_sessions')->findOne([
                'user_id' => $pin['admin_id'], 'session_digest' => new Binary(hex2bin($pin['admin_session'])),
                'revoked_at' => ['$exists' => false],
            ], ['session' => $tx]);
            $anchor = $this->authorityRow('sessions', $pin['admin_session'], $tx, $pin['admin_id']);
            $now = (int) (string) $this->access->now();
            if (! $adminSession || (int) (string) $adminSession['expires_at'] <= $now || (int) (string) $adminSession['created_at'] > $now
                || (int) $adminSession['security_epoch'] !== (int) $anchor['epoch']
                || ! SyntheticMfaTrust::valid($this->access->db(), $pin['admin_id'], $adminSession, $anchor, $tx)) {
                throw new SecurityStateUnavailable('Approving recovery session no longer current.');
            }
        }

        return SyntheticIdentityRegistry::hash([
            $this->accountState($user, $tx, $operation === 'privileged'),
            $operation === 'lost_email' ? $this->accountState($pin['admin_id'], $tx, true) : null,
            $identity, $adminSession === null ? null : $this->sourceHash($adminSession),
        ]);
    }

    private function authenticateUnconfirmed(string $operation, string $case, #[\SensitiveParameter] string $token, Session $tx): void
    {
        if ($operation === 'lost_email') {
            $pin = $this->access->authority()->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $case], ['session' => $tx]);
            abort_unless($pin, 401);
            abort_unless(isset($pin['email'], $pin['token_digest']) && hash_equals($pin['token_digest'],
                bin2hex(app(SyntheticAuthCrypto::class)->digest($case, 'synthetic.recovery.password.v1', hash('sha256', $pin['email']), $token))), 401);
        } else {
            $pin = $this->access->authority()->selectCollection('privileged_intakes_v1')->findOne(['_id' => $case], ['session' => $tx]);
            abort_unless($pin, 401);
            abort_unless($pin['authorized'] === true && hash_equals($pin['owner_digest'], hash('sha256', 'privileged-owner:'.$case.':'.$token)), 401);
        }
        abort_unless((int) (string) $pin['expires_at'] > (int) (string) $this->access->now(), 401);
    }
}
