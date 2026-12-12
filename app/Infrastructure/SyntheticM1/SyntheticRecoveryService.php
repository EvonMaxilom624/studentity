<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndUpdate;

final class SyntheticRecoveryService
{
    public function __construct(private SyntheticStaffAccess $access, private SyntheticIdentityRegistry $identity, private SyntheticAuthCrypto $crypto, private ?\Closure $beforeConsume = null) {}

    private function self(string $user, string $digest, Session $tx): mixed
    {
        return app(SyntheticSelfAccess::class)->current($user, $digest, $tx);
    }

    private function subject(string $user, Session $tx): mixed
    {
        $subject = $this->identity->subject($user, $tx);
        abort_if($subject['blocked'] || $subject['canonical_id'] !== $user || in_array($subject['status'], ['linked', 'merged'], true), 409);

        return $subject;
    }

    private function live(string $id, Session $tx): array
    {
        $pin = $this->access->authority()->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $id], ['session' => $tx]);
        abort_if(! $pin, 404);
        $local = $this->access->db()->selectCollection('recovery_cases')->findOne(['_id' => $id], ['session' => $tx]);
        abort_unless($local && hash_equals($pin['local_hash'], SyntheticIdentityRegistry::hash($local)), 503);
        abort_unless((int) (string) $pin['expires_at'] > (int) (string) $this->access->now(), 409);

        return [$pin, $local];
    }

    private function target(mixed $pin, Session $tx): mixed
    {
        $state = new SyntheticAccountState($this->access->db());
        $context = $state->lock($pin['user_id'], (int) $pin['epoch'], $tx);
        abort_unless($context->kind->value === 'student' && SyntheticAccountState::eligible(['kind' => 'student', 'account_state' => $context->accountState], true), 403);
        abort_unless(hash_equals($pin['authorization'], $context->authorizationDigest())
            && hash_equals($pin['credential_fingerprint'], SyntheticAccountState::credentialFingerprint($this->access->db(), $pin['user_id'], $tx))
            && hash_equals($pin['email_fingerprint'], self::emails($this->access->db(), $pin['user_id'], $tx)), 409);
        $state->checkpoint($context, $tx);
        $subject = $this->subject($pin['user_id'], $tx);
        abort_unless((string) $pin['subject_revision'] === (string) $subject['revision'], 409);

        return $context;
    }

    public static function emails(Database $db, string $id, ?Session $tx = null): string
    {
        $rows = [];
        foreach ($db->selectCollection('user_emails')->find(['user_id' => $id, 'is_current' => true], ['sort' => ['_id' => 1]] + ($tx ? ['session' => $tx] : [])) as $row) {
            $rows[] = [$row['_id'], $row['email'], $row['email_normalized'], $row['is_primary'], $row['verified_at'] ?? null, $row['retired_at'] ?? null];
        }

        return SyntheticIdentityRegistry::hash($rows);
    }

    private function save(mixed $pin, mixed $local, array $changes, array $fields, Session $tx): void
    {
        abort_unless((int) (string) $pin['expires_at'] > (int) (string) $this->access->now(), 409);
        $row = (array) $local;
        foreach ($changes as $k => $v) {
            $row[$k] = $v;
        }
        $this->access->db()->selectCollection('recovery_cases')->replaceOne(['_id' => $pin['_id']], $row, ['session' => $tx]);
        $fields['local_hash'] = SyntheticIdentityRegistry::hash($row);
        $r = $this->access->authority()->selectCollection('lost_email_recoveries_v1')->updateOne(['_id' => $pin['_id'], 'state' => $pin['state'], 'local_hash' => $pin['local_hash'], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]], ['$set' => $fields], ['session' => $tx]);
        abort_unless($r->getMatchedCount() === 1, 409);
    }

    public function request(string $user, string $digest, array $input): array
    {
        return $this->access->run(function (Session $tx) use ($user, $digest, $input): array {
            $context = $this->self($user, $digest, $tx);
            $subject = $this->subject($user, $tx);
            $id = (string) Str::uuid();
            $now = $this->access->now();
            $local = ['_id' => $id, 'target_user_id' => $user, 'risk_tier' => 'high', 'status' => 'open', 'custodian_decisions' => [], 'created_at' => $now, 'schema_version' => 1,
                'evidence_summary' => hash('sha256', $input['reason'])];
            $this->access->db()->selectCollection('recovery_cases')->insertOne($local, ['session' => $tx]);
            $this->access->authority()->selectCollection('lost_email_recoveries_v1')->insertOne([
                '_id' => $id, 'user_id' => $user, 'state' => 'open', 'local_hash' => SyntheticIdentityRegistry::hash($local),
                'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest(),
                'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($this->access->db(), $user, $tx),
                'email_fingerprint' => self::emails($this->access->db(), $user, $tx), 'subject_revision' => new Int64((string) $subject['revision']),
                'refs' => $input['evidenceRefs'] ?? [], 'expires_at' => new UTCDateTime((int) (string) $now + 900000), 'admin_id' => '', 'admin_session' => '',
            ], ['session' => $tx]);
            $this->access->audit($context, 'recovery.request', $id, $tx);

            return ['id' => $id, 'status' => 'open'];
        });
    }

    private function evidence(mixed $pin, Session $tx): array
    {
        $subject = $this->subject($pin['user_id'], $tx);
        $bundle = $this->identity->bundle(iterator_to_array($pin['refs']), $pin['user_id'], $subject['program_id'], 'heightened', $tx);
        abort_unless($bundle['canonicalId'] === $pin['user_id'], 409);
        if ($subject['verified']) {
            abort_unless($subject['university_id'] === $bundle['universityId'], 409);
        }
        $this->identity->lockProgram($subject['program_id'], $bundle['year'], $tx);
        $this->identity->freshEvidence($bundle['rows'], $tx);

        return $bundle;
    }

    public function decide(string $actor, string $digest, string $id, array $input): array
    {
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($actor, $digest, $id, $input): array {
            $admin = $this->access->admin($actor, $digest, 'admin.recovery', $tx);
            [$pin,$local] = $this->live($id, $tx);
            abort_unless($pin['state'] === 'open' && $pin['user_id'] !== $actor, 409);
            $this->target($pin, $tx);
            if ($input['decision'] === 'approve') {
                abort_unless(in_array($input['evidenceRef'] ?? '', iterator_to_array($pin['refs']), true), 422);
                $bundle = $this->evidence($pin, $tx);
            }
            $status = $input['decision'] === 'approve' ? 'approved' : 'rejected';
            $this->save($pin, $local, ['status' => $status, 'decided_by' => $actor, 'decided_at' => $this->access->now(), 'decision_reason_hash' => hash('sha256', $input['reason'])],
                ['state' => $status, 'admin_id' => $actor, 'admin_session' => $digest, 'admin_authorization' => SyntheticIdentityRegistry::hash([$admin->authorizationDigest(), isset($bundle) ? $this->evidenceHash($bundle) : null]), 'expires_at' => new UTCDateTime((int) (string) $this->access->now() + 300000)], $tx);
            $this->access->admin($actor, $digest, 'admin.recovery', $tx);
            $this->access->audit($admin, 'recovery.decision', $id, $tx);

            return ['id' => $id, 'status' => $status];
        });
    }

    private function evidenceHash(array $bundle): string
    {
        foreach ($bundle['rows'] as $i => $row) {
            $copy = (array) $row;
            unset($copy['usage_revision']);
            $bundle['rows'][$i] = $copy;
        }

        return SyntheticIdentityRegistry::hash($bundle);
    }

    private function approved(mixed $pin, Session $tx): mixed
    {
        abort_unless($pin['state'] === 'approved', 409);
        $target = $this->target($pin, $tx);
        $admin = $this->access->admin($pin['admin_id'], $pin['admin_session'], 'admin.recovery', $tx);
        $bundle = $this->evidence($pin, $tx);
        abort_unless(hash_equals($pin['admin_authorization'], SyntheticIdentityRegistry::hash([$admin->authorizationDigest(), $this->evidenceHash($bundle)])), 409);

        return $target;
    }

    private function mail(string $case, string $kind, string $recipient, #[\SensitiveParameter] string $secret, Session $tx): void
    {
        $id = (string) Str::uuid();
        $cipher = $this->crypto->cipher();
        $this->access->authority()->selectCollection('recovery_mailbox_v1')->insertOne([
            '_id' => $id, 'case_id' => $case, 'created_at' => $this->access->now(),
            'ciphertext' => $cipher->seal(json_encode(['kind' => $kind, 'recipient' => $recipient, 'secret' => $secret], JSON_THROW_ON_ERROR), 'synthetic.recovery.mail.v1:'.$id),
        ], ['session' => $tx]);
    }

    private function proofDigest(string $id, string $kind, string $email, #[\SensitiveParameter] string $secret): string
    {
        return bin2hex($this->crypto->digest($id, 'synthetic.recovery.'.$kind.'.v1', hash('sha256', $email), $secret));
    }

    public function startEmail(string $user, string $digest, string $id, string $email): array
    {
        $email = strtolower(trim($email));
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && str_ends_with($email, '@example.invalid') && strlen($email) <= 254, 422);

        return $this->access->run(function (Session $tx) use ($user, $digest, $id, $email): array {
            $this->self($user, $digest, $tx);
            [$pin,$local] = $this->live($id, $tx);
            abort_unless($pin['user_id'] === $user, 403);
            $context = $this->approved($pin, $tx);
            abort_if(isset($pin['phase']), 409); // A resend never resets the independent guess budget.
            abort_if($this->access->db()->selectCollection('user_emails')->findOne(['email_normalized' => $email, 'is_current' => true], ['session' => $tx]), 409);
            $code = (string) random_int(100000, 999999);
            $this->save($pin, $local, [], ['email' => $email, 'phase' => 'otp', 'attempts' => 0, 'code_digest' => $this->proofDigest($id, 'otp', $email, $code)], $tx);
            $this->mail($id, 'email_otp', $email, $code, $tx);
            $this->access->audit($context, 'recovery.email_start', $id, $tx);

            return ['accepted' => true];
        });
    }

    private function reserve(string $id, string $phase, #[\SensitiveParameter] string $secret): mixed
    {
        $collection = $this->access->authority()->selectCollection('lost_email_recoveries_v1');
        $pin = $collection->findOneAndUpdate(['_id' => $id, 'state' => 'approved', 'phase' => $phase, 'attempts' => ['$lt' => 5], '$expr' => ['$gt' => ['$expires_at', '$$NOW']]],
            ['$inc' => ['attempts' => 1]], ['returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_if(! $pin, 409);
        $field = $phase === 'otp' ? 'code_digest' : 'token_digest';
        abort_unless(hash_equals($pin[$field], $this->proofDigest($id, $phase, $pin['email'], $secret)), 401);

        return $pin;
    }

    public function confirmEmail(string $user, string $digest, string $id, #[\SensitiveParameter] string $code): array
    {
        // Do not let another authenticated subject burn the owner's one-use budget.
        $pin = $this->access->authority()->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $id]);
        abort_unless($pin && $pin['user_id'] === $user, 403);
        $ticket = $this->reserve($id, 'otp', $code);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($user, $digest, $id, $ticket): array {
            $this->self($user, $digest, $tx);
            [$pin,$local] = $this->live($id, $tx);
            $context = $this->approved($pin, $tx);
            abort_unless(($pin['phase'] ?? null) === 'otp' && hash_equals($pin['code_digest'], $ticket['code_digest']), 409);
            $token = bin2hex(random_bytes(32));
            $this->save($pin, $local, [], ['phase' => 'password', 'attempts' => 0, 'token_digest' => $this->proofDigest($id, 'password', $pin['email'], $token)], $tx);
            $this->mail($id, 'completion', $pin['email'], $token, $tx);
            $this->access->audit($context, 'recovery.email_verified', $id, $tx);

            return ['accepted' => true];
        });
    }

    public function complete(string $id, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $newPassword): array
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/D', $token), 401);
        abort_if(mb_strlen($newPassword) < 10 || strlen($newPassword) > 72 || str_contains($newPassword, chr(0)), 422);
        $hash = app('hash')->make($newPassword);
        $ticket = $this->reserve($id, 'password', $token);
        if ($this->beforeConsume) {
            ($this->beforeConsume)();
        }

        return $this->access->run(function (Session $tx) use ($id, $ticket, $hash, $token, $newPassword): array {
            app(SyntheticRecoveryCompletionReceipts::class)->assertUncompleted('lost_email', $id, $tx);
            [$pin,$local] = $this->live($id, $tx);
            $context = $this->approved($pin, $tx);
            abort_unless(($pin['phase'] ?? null) === 'password' && hash_equals($pin['token_digest'], $ticket['token_digest']), 409);
            $now = $this->access->now();
            $user = $pin['user_id'];
            $email = $pin['email'];
            abort_if($this->access->db()->selectCollection('user_emails')->findOne(['email_normalized' => $email, 'is_current' => true], ['session' => $tx]), 409);
            $oldEmails = $this->access->db()->selectCollection('user_emails')->find(['user_id' => $user, 'is_current' => true], ['session' => $tx])->toArray();
            $this->access->db()->selectCollection('user_emails')->updateMany(['user_id' => $user, 'is_current' => true], ['$set' => ['is_current' => false, 'is_primary' => false, 'retired_at' => $now]], ['session' => $tx]);
            $this->access->db()->selectCollection('user_emails')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $user, 'email' => $email, 'email_normalized' => $email, 'is_current' => true, 'is_primary' => true, 'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $this->access->db()->selectCollection('credentials')->updateMany(['user_id' => $user, 'credential_type' => 'password', 'invalidated_at' => ['$exists' => false]], ['$set' => ['invalidated_at' => $now]], ['session' => $tx]);
            $this->access->db()->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $user, 'credential_type' => 'password', 'secret_hash' => $hash, 'created_at' => $now, 'schema_version' => 1], ['session' => $tx]);
            $this->access->db()->selectCollection('users')->updateOne(['_id' => $user, 'security_epoch' => $context->securityEpoch], ['$set' => ['security_epoch' => new Int64($context->securityEpoch + 1), 'updated_at' => $now]], ['session' => $tx]);
            $next = (new SyntheticAccountState($this->access->db()))->context($user, $tx);
            $r = $this->access->authority()->selectCollection('accounts')->updateOne(['_id' => $user, 'epoch' => $context->securityEpoch, 'authorization' => $context->authorizationDigest()],
                ['$set' => ['epoch' => $next->securityEpoch, 'authorization' => $next->authorizationDigest(),
                    'credential_fingerprint' => SyntheticAccountState::credentialFingerprint($this->access->db(), $user, $tx),
                    'email_fingerprint' => self::emails($this->access->db(), $user, $tx)]], ['session' => $tx]);
            abort_unless($r->getMatchedCount() === 1, 409);
            $this->access->db()->selectCollection('user_sessions')->updateMany(['user_id' => $user], ['$set' => ['revoked_at' => $now]], ['session' => $tx]);
            $this->access->authority()->selectCollection('sessions')->updateMany(['user' => $user], ['$set' => ['revoked' => true]], ['session' => $tx]);
            $this->access->db()->selectCollection('auth_challenges')->updateMany(['user_id' => $user, 'consumed_at' => ['$exists' => false]], ['$set' => ['consumed_at' => $now]], ['session' => $tx]);
            $this->access->authority()->selectCollection('authentication_challenges_v1')->updateMany(['user_id' => $user, 'state' => 'pending'], ['$set' => ['state' => 'consumed', 'consumed_at' => $now]], ['session' => $tx]);
            $this->save($pin, $local, ['status' => 'closed', 'completed_at' => $now], ['state' => 'closed', 'phase' => 'consumed'], $tx);
            foreach ($oldEmails as $old) {
                $this->mail($id, 'security_old', $old['email_normalized'], 'Synthetic account recovery completed.', $tx);
            }
            $this->mail($id, 'security_new', $email, 'Synthetic account recovery completed.', $tx);
            abort_unless((int) (string) $pin['expires_at'] > (int) (string) $this->access->now(), 409);
            $this->evidence($pin, $tx);
            $this->access->admin($pin['admin_id'], $pin['admin_session'], 'admin.recovery', $tx);
            $this->access->audit($context, 'recovery.complete', $id, $tx);

            app(SyntheticRecoveryCompletionReceipts::class)->record('lost_email', $id, $token, $newPassword, $tx);

            return ['accepted' => true];
        });
    }
}
