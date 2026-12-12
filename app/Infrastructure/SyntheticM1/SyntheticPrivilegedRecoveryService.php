<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\Totp;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\ResourceScope;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

final class SyntheticPrivilegedRecoveryService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticMfaCrypto $crypto, private ?\Closure $beforeConsume = null) {}

    private static function stable(mixed $row): array
    {
        $copy = (array) $row;
        unset($copy['usage_revision'],$copy['attempts'],$copy['used']);

        return $copy;
    }

    private function lock(string $name, mixed $row, Session $tx): void
    {
        $filter = (array) $row;
        unset($filter['usage_revision'],$filter['attempts']);
        $filter['$expr'] = ['$gt' => ['$expires_at', '$$NOW']];
        abort_unless((int) (string) $row['expires_at'] > (int) (string) $this->access->now(), 409);
        $r = $this->access->authority()->selectCollection($name)->updateOne($filter, ['$inc' => ['usage_revision' => new Int64(1)]], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
    }

    private function source(string $id, Session $tx): array
    {
        $intake = $this->access->authority()->selectCollection('privileged_intakes_v1')->findOne(['_id' => $id, 'authorized' => true], ['session' => $tx]);
        abort_if(! $intake, 403);
        $this->lock('privileged_intakes_v1', $intake, $tx);
        $rows = [];
        $kinds = [];
        $sources = [];
        foreach ($intake['evidence_refs'] as $ref) {
            $row = $this->access->authority()->selectCollection('privileged_evidence_v1')->findOne(['_id' => $ref, 'target_id' => $intake['target_id'], 'person_key' => $intake['person_key'], 'authorized' => true], ['session' => $tx]);
            abort_if(! $row, 403);
            $this->lock('privileged_evidence_v1', $row, $tx);
            $rows[] = self::stable($row);
            $kinds[] = $row['kind'];
            $sources[] = $row['source_id'];
        }
        sort($kinds);
        abort_unless($kinds === ['independent_review', 'official_identity', 'university_appointment'] && count(array_unique($sources)) === 3, 403);

        return [$intake, SyntheticIdentityRegistry::hash([self::stable($intake), $rows])];
    }

    private function target(mixed $intake, Session $tx): mixed
    {
        $state = new SyntheticAccountState($this->access->db());
        $context = $state->lock($intake['target_id'], (int) (string) $intake['epoch'], $tx);
        abort_unless($context->kind->value === 'system_admin' && $context->accountState === 'active', 403);
        $checkpoint = $this->access->authority()->selectCollection('accounts')->findOne(['_id' => $context->userId], ['session' => $tx]);
        abort_unless($checkpoint && (int) $checkpoint['epoch'] === $context->securityEpoch
            && hash_equals($intake['authorization'], $context->authorizationDigest())
            && hash_equals($checkpoint['authorization'], $context->authorizationDigest())
            && hash_equals($checkpoint['credential_fingerprint'], $intake['credential_fingerprint'])
            && hash_equals($intake['credential_fingerprint'], SyntheticAccountState::credentialFingerprint($this->access->db(), $context->userId, $tx))
            && hash_equals($intake['email_fingerprint'], SyntheticRecoveryService::emails($this->access->db(), $context->userId, $tx))
            && (! isset($checkpoint['email_fingerprint']) || hash_equals($checkpoint['email_fingerprint'], $intake['email_fingerprint']))
            && (! isset($checkpoint['recovery_hold']) || $checkpoint['recovery_hold'] === $intake['_id']), 409);
        $mfa = $this->access->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $context->userId], ['session' => $tx]);
        abort_unless($mfa && hash_equals($intake['mfa_fingerprint'], SyntheticIdentityRegistry::hash([$mfa['credential_id'], $mfa['generation'], $mfa['secret_hash']])), 409);
        $local = $this->access->db()->selectCollection('credentials')->findOne(['_id' => $mfa['credential_id'], 'user_id' => $context->userId, 'credential_type' => 'totp', 'mfa_generation' => $mfa['generation'], 'invalidated_at' => ['$exists' => false]], ['session' => $tx]);
        abort_unless($local && hash_equals($mfa['secret_hash'], hash('sha256', $local['encrypted_secret']->getData())), 409);
        $email = $this->access->db()->selectCollection('user_emails')->findOne(['user_id' => $context->userId, 'email_normalized' => $intake['recipient'], 'is_current' => true, 'verified_at' => ['$exists' => true], 'retired_at' => ['$exists' => false]], ['session' => $tx]);
        abort_unless($email && str_ends_with($intake['recipient'], '@example.invalid'), 403);
        $r = $this->access->authority()->selectCollection('accounts')->updateOne(['_id' => $context->userId, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest()], ['$set' => ['recovery_hold' => $intake['_id']], '$inc' => ['auth_admission_revision' => 1]], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);

        return $context;
    }

    private function existing(string $id, string $source, Session $tx): array
    {
        $pin = $this->access->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $id], ['session' => $tx]);
        abort_if(! $pin, 409);
        $local = $this->access->db()->selectCollection('recovery_cases')->findOne(['_id' => $id], ['session' => $tx]);
        abort_unless($local && hash_equals($pin['local_hash'], SyntheticIdentityRegistry::hash($local)), 503);
        abort_unless(hash_equals($pin['source_hash'], $source), 409);

        return [$pin, $local];
    }

    private function save(mixed $pin, mixed $local, array $changes, array $fields, Session $tx): void
    {
        $row = (array) $local;
        foreach ($changes as $k => $v) {
            $row[$k] = $v;
        }
        $this->access->db()->selectCollection('recovery_cases')->replaceOne(['_id' => $pin['_id']], $row, ['session' => $tx]);
        $fields['local_hash'] = SyntheticIdentityRegistry::hash($row);
        $fields['version'] = new Int64((int) (string) $pin['version'] + 1);
        $r = $this->access->authority()->selectCollection('privileged_recoveries_v1')->updateOne(['_id' => $pin['_id'], 'version' => $pin['version'], 'state' => $pin['state'], 'local_hash' => $pin['local_hash']], ['$set' => $fields], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
    }

    private function audit(string $id, string $ability, Session $tx): void
    {
        app(AccessDecisionAuditRecorder::class)->record(null, new ResourceScope('privileged_recovery', $id), $ability, new AccessDecision(true, 'accepted', 200), (string) Str::uuid(), $tx);
    }

    private function appointment(mixed $intake, mixed $assertion, Session $tx): mixed
    {
        $row = $this->access->authority()->selectCollection('custodian_appointments_v1')->findOne(['_id' => $assertion['appointment_ref'], 'authorized' => true], ['session' => $tx]);
        abort_unless($row && ! in_array($row['principal_id'], [$intake['target_id'], $intake['person_key']], true), 403);
        $this->lock('custodian_appointments_v1', $row, $tx);
        $age = $this->access->now()->toDateTime()->getTimestamp() - $assertion['mfa_at']->toDateTime()->getTimestamp();
        abort_unless($age >= 0 && $age <= 300, 403);
        $this->lock('custodian_assertions_v1', $assertion, $tx);

        return $row;
    }

    private function approvals(mixed $intake, mixed $pin, Session $tx): void
    {
        abort_unless(count($pin['approvals']) === 2, 409);
        $principals = [];
        $designations = [];
        foreach ($pin['approvals'] as $entry) {
            $assertion = $this->access->authority()->selectCollection('custodian_assertions_v1')->findOne(['_id' => $entry['assertion'], 'case_id' => $intake['_id'], 'used' => true, 'decision' => 'approve', 'source_hash' => $pin['source_hash']], ['session' => $tx]);
            abort_if(! $assertion, 403);
            $appointment = $this->appointment($intake, $assertion, $tx);
            abort_unless(hash_equals($entry['appointment_hash'], SyntheticIdentityRegistry::hash(self::stable($appointment))) && hash_equals($entry['assertion_hash'], SyntheticIdentityRegistry::hash(self::stable($assertion))), 409);
            $principals[] = $appointment['principal_id'];
            $designations[] = $appointment['designation_id'];
        }
        abort_unless(count(array_unique($principals)) === 2 && count(array_unique($designations)) === 2, 403);
    }

    public function approve(string $id, array $input, #[\SensitiveParameter] string $proof): array
    {
        abort_unless(preg_match('/\A([a-f0-9-]{36})\.([a-f0-9]{64})\z/D', $proof, $parts), 401);
        $ticket = $this->access->authority()->selectCollection('custodian_assertions_v1')->findOneAndUpdate(['_id' => $parts[1], 'case_id' => $id, 'used' => false, '$or' => [['attempts' => ['$exists' => false]], ['attempts' => ['$lt' => 5]]], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]],
            ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_unless($ticket && hash_equals($ticket['proof_digest'], hash('sha256', 'custodian:'.$parts[1].':'.$parts[2])), 401);
        abort_unless($ticket['appointment_ref'] === $input['custodianAppointmentRef'] && $ticket['decision'] === $input['decision'] && $ticket['evidence_ref'] === $input['evidenceRef'], 403);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($id, $input, $ticket): array {
            [$intake,$source] = $this->source($id, $tx);
            $this->target($intake, $tx);
            abort_unless(hash_equals($ticket['source_hash'], $source) && in_array($ticket['evidence_ref'], iterator_to_array($intake['evidence_refs']), true), 409);
            $assertion = $this->access->authority()->selectCollection('custodian_assertions_v1')->findOne(['_id' => $ticket['_id'], 'used' => false], ['session' => $tx]);
            abort_if(! $assertion, 409);
            abort_unless(hash_equals(SyntheticIdentityRegistry::hash(self::stable($ticket)), SyntheticIdentityRegistry::hash(self::stable($assertion))), 409);
            $appointment = $this->appointment($intake, $assertion, $tx);
            $pin = $this->access->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $id], ['session' => $tx]);
            if (! $pin) {
                $local = ['_id' => $id, 'target_user_id' => $intake['target_id'], 'risk_tier' => 'administrator', 'status' => 'open', 'custodian_decisions' => [], 'created_at' => $this->access->now(), 'schema_version' => 1];
                $pin = ['_id' => $id, 'state' => 'open', 'source_hash' => $source, 'local_hash' => SyntheticIdentityRegistry::hash($local), 'version' => new Int64(0), 'approvals' => [], 'attempts' => 0, 'draft' => new Binary(''), 'credential_id' => '', 'generation' => 0];
                $this->access->db()->selectCollection('recovery_cases')->insertOne($local, ['session' => $tx]);
                $this->access->authority()->selectCollection('privileged_recoveries_v1')->insertOne($pin, ['session' => $tx]);
            } else {
                [$pin,$local] = $this->existing($id, $source, $tx);
            }
            abort_unless($pin['state'] === 'open', 409);
            $entries = is_array($pin['approvals']) ? $pin['approvals'] : iterator_to_array($pin['approvals']);
            foreach ($entries as $entry) {
                abort_if($entry['principal'] === $appointment['principal_id'] || $entry['designation'] === $appointment['designation_id'], 403);
            }
            $r = $this->access->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $ticket['_id'], 'used' => false], ['$set' => ['used' => true]], ['session' => $tx]);
            abort_unless($r->getMatchedCount() === 1, 409);
            $entries[] = ['ref' => $appointment['_id'], 'principal' => $appointment['principal_id'], 'designation' => $appointment['designation_id'], 'assertion' => $assertion['_id'], 'appointment_hash' => SyntheticIdentityRegistry::hash(self::stable($appointment)), 'assertion_hash' => SyntheticIdentityRegistry::hash(self::stable($assertion))];
            $status = $input['decision'] === 'deny' ? 'rejected' : (count($entries) === 2 ? 'approved' : 'open');
            $decisions = is_array($local['custodian_decisions']) ? $local['custodian_decisions'] : iterator_to_array($local['custodian_decisions']);
            $decisions[] = ['custodian_ref' => $appointment['_id'], 'decision' => $input['decision'], 'evidence_ref' => $input['evidenceRef'], 'decided_at' => $this->access->now()];
            $assertion = (array) $assertion;
            $assertion['used'] = true;
            $this->source($id, $tx);
            $this->appointment($intake, $assertion, $tx);
            if ($status === 'approved') {
                $review = (array) $pin;
                $review['approvals'] = $entries;
                $this->approvals($intake, $review, $tx);
            }
            $this->save($pin, $local, ['status' => $status, 'custodian_decisions' => $decisions], ['state' => $status, 'approvals' => $entries], $tx);
            $this->audit($id, 'privileged_recovery.custodian', $tx);

            return ['id' => $id, 'status' => $status];
        });
    }

    private function reserve(string $id, #[\SensitiveParameter] string $token, string $state): void
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $token), 401);
        $pin = $this->access->authority()->selectCollection('privileged_recoveries_v1')->findOneAndUpdate(['_id' => $id, 'state' => $state, 'attempts' => ['$lt' => 5]], ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_if(! $pin, 409);
        $intake = $this->access->authority()->selectCollection('privileged_intakes_v1')->findOne(['_id' => $id]);
        abort_unless($intake && hash_equals($intake['owner_digest'], hash('sha256', 'privileged-owner:'.$id.':'.$token)), 401);
    }

    public function begin(string $id, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): array
    {
        abort_if(mb_strlen($password) < 10 || strlen($password) > 72 || str_contains($password, chr(0)), 422);
        $hash = app('hash')->make($password);
        $this->reserve($id, $token, 'approved');
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($id, $hash): array {
            [$intake,$source] = $this->source($id, $tx);
            [$pin,$local] = $this->existing($id, $source, $tx);
            abort_unless($pin['state'] === 'approved', 409);
            $this->target($intake, $tx);
            $this->approvals($intake, $pin, $tx);
            $old = $this->access->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $intake['target_id']], ['session' => $tx]);
            abort_unless($old['generation'] >= 1 && $old['generation'] < 2147483647, 409);
            $generation = $old['generation'] + 1;
            $credential = (string) Str::uuid();
            $seed = random_bytes(20);
            $cipher = $this->crypto->cipher();
            $draft = $cipher->seal(json_encode(['seed' => base64_encode($seed), 'password_hash' => $hash], JSON_THROW_ON_ERROR), 'synthetic.privileged.draft.v1:'.$id);
            $this->source($id, $tx);
            $this->approvals($intake, $pin, $tx);
            $this->save($pin, $local, [], ['state' => 'enrolled', 'draft' => $draft, 'credential_id' => $credential, 'generation' => $generation, 'attempts' => 0], $tx);
            $this->audit($id, 'privileged_recovery.enroll', $tx);

            return ['challengeId' => $id, 'provisioningUri' => 'otpauth://totp/Studentity:'.rawurlencode($intake['recipient']).'?secret='.Totp::base32($seed).'&issuer=Studentity&algorithm=SHA1&digits=6&period=30'];
        });
    }

    public function complete(string $id, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $code): array
    {
        $this->reserve($id, $token, 'enrolled');
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($id, $code, $token): array {
            app(SyntheticRecoveryCompletionReceipts::class)->assertUncompleted('privileged', $id, $tx);
            [$intake,$source] = $this->source($id, $tx);
            [$pin,$local] = $this->existing($id, $source, $tx);
            abort_unless($pin['state'] === 'enrolled', 409);
            $context = $this->target($intake, $tx);
            $this->approvals($intake, $pin, $tx);
            $cipher = $this->crypto->cipher();
            $draft = json_decode($cipher->open($pin['draft'], $cipher->keyId, 'synthetic.privileged.draft.v1:'.$id), true, 16, JSON_THROW_ON_ERROR);
            $seed = base64_decode($draft['seed'], true);
            $step = Totp::match($seed, $code, $this->access->now()->toDateTime()->getTimestamp());
            abort_if($step === null, 401);
            $now = $this->access->now();
            $user = $intake['target_id'];
            $credential = $pin['credential_id'];
            $generation = $pin['generation'];
            $this->access->db()->selectCollection('credentials')->updateMany(['user_id' => $user, 'invalidated_at' => ['$exists' => false]], ['$set' => ['invalidated_at' => $now]], ['session' => $tx]);
            $this->access->db()->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $user, 'credential_type' => 'password', 'secret_hash' => $draft['password_hash'], 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $encrypted = $cipher->seal($seed, 'synthetic.mfa.credential.v1:'.$user.':'.$credential.':'.$generation);
            $this->access->db()->selectCollection('credentials')->insertOne(['_id' => $credential, 'user_id' => $user, 'credential_type' => 'totp', 'encrypted_secret' => $encrypted, 'payload_key_id' => $cipher->keyId, 'mfa_generation' => $generation, 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $this->access->authority()->selectCollection('mfa_credentials_v1')->replaceOne(['_id' => $user], ['_id' => $user, 'credential_id' => $credential, 'generation' => $generation, 'secret_hash' => hash('sha256', $encrypted->getData()), 'last_step' => new Int64($step)], ['session' => $tx]);
            $this->access->db()->selectCollection('users')->updateOne(['_id' => $user, 'security_epoch' => $context->securityEpoch], ['$set' => ['security_epoch' => new Int64($context->securityEpoch + 1), 'updated_at' => $now]], ['session' => $tx]);
            $next = (new SyntheticAccountState($this->access->db()))->context($user, $tx);
            $r = $this->access->authority()->selectCollection('accounts')->updateOne(['_id' => $user, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(), 'recovery_hold' => $id],
                ['$set' => ['epoch' => $next->securityEpoch, 'authorization' => $next->authorizationDigest(), 'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($this->access->db(), $user, $tx), 'email_fingerprint' => SyntheticRecoveryService::emails($this->access->db(), $user, $tx)], '$unset' => ['recovery_hold' => '']], ['session' => $tx]);
            abort_unless($r->getMatchedCount() === 1, 409);
            $this->access->db()->selectCollection('user_sessions')->updateMany(['user_id' => $user], ['$set' => ['revoked_at' => $now]], ['session' => $tx]);
            $this->access->authority()->selectCollection('sessions')->updateMany(['user' => $user], ['$set' => ['revoked' => true]], ['session' => $tx]);
            $this->access->db()->selectCollection('auth_challenges')->updateMany(['user_id' => $user, 'consumed_at' => ['$exists' => false]], ['$set' => ['consumed_at' => $now]], ['session' => $tx]);
            foreach (['mfa_enrollments_v1', 'authentication_challenges_v1'] as $name) {
                $this->access->authority()->selectCollection($name)->updateMany(['user_id' => $user, 'state' => 'pending'], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            }
            $this->access->authority()->selectCollection('mfa_bootstrap_permits_v1')->updateOne(['_id' => $user, 'state' => 'open'], ['$set' => ['state' => 'consumed']], ['session' => $tx]);
            $this->source($id, $tx);
            $this->approvals($intake, $pin, $tx);
            abort_unless(abs($step - intdiv($this->access->now()->toDateTime()->getTimestamp(), 30)) <= 1, 401);
            $this->save($pin, $local, ['status' => 'closed', 'completed_at' => $now], ['state' => 'closed', 'draft' => new Binary('')], $tx);
            $mail = (string) Str::uuid();
            $this->access->authority()->selectCollection('recovery_mailbox_v1')->insertOne(['_id' => $mail, 'case_id' => $id, 'created_at' => $now, 'ciphertext' => $cipher->seal(json_encode(['kind' => 'privileged_security', 'recipient' => $intake['recipient'], 'message' => 'Synthetic administrator recovery completed.'], JSON_THROW_ON_ERROR), 'synthetic.privileged.mail.v1:'.$mail)], ['session' => $tx]);
            $this->audit($id, 'privileged_recovery.complete', $tx);

            app(SyntheticRecoveryCompletionReceipts::class)->record('privileged', $id, $token, $code, $tx);

            return ['accepted' => true];
        });
    }
}
