<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Authentication\Totp;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticAccountState;
use App\Infrastructure\SyntheticM1\SyntheticCredentialProvider;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticPrivilegedRecoverySchema;
use App\Infrastructure\SyntheticM1\SyntheticPrivilegedRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use App\Models\AuthenticatedUser;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1CustodianRecoveryTest extends SyntheticM1TestCase
{
    private string $case;

    private string $owner;

    private array $refs = [];

    private array $appointments = [];

    private array $assertions = [];

    private array $proofs = [];

    private string $oldSeed;

    private string $oldCredential;

    private function authority(): Database
    {
        return new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32))]);
        SyntheticPrivilegedRecoverySchema::check($this->db, true);
        $this->case = (string) Str::uuid();
        $this->owner = bin2hex(random_bytes(32));
        $now = new UTCDateTime;
        $expires = new UTCDateTime((time() + 240) * 1000);
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'system_admin'], '$unset' => ['system_id' => '']]);
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['role_name' => 'system_admin']]);
        $this->authorizeFixtureState();
        $this->oldCredential = (string) Str::uuid();
        $this->oldSeed = random_bytes(20);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $encrypted = $cipher->seal($this->oldSeed, 'synthetic.mfa.credential.v1:'.$this->id.':'.$this->oldCredential.':1');
        $this->db->selectCollection('credentials')->insertOne(['_id' => $this->oldCredential, 'user_id' => $this->id, 'credential_type' => 'totp', 'encrypted_secret' => $encrypted, 'payload_key_id' => $cipher->keyId, 'mfa_generation' => 1, 'created_at' => $now, 'schema_version' => 1]);
        $this->authority()->selectCollection('mfa_credentials_v1')->insertOne(['_id' => $this->id, 'credential_id' => $this->oldCredential, 'generation' => 1, 'secret_hash' => hash('sha256', $encrypted->getData()), 'last_step' => new Int64(0)]);
        $evidence = [];
        foreach (['university_appointment', 'official_identity', 'independent_review'] as $kind) {
            $ref = (string) Str::uuid();
            $this->refs[] = $ref;
            $row = ['_id' => $ref, 'target_id' => $this->id, 'kind' => $kind, 'person_key' => 'SYN-P-'.$this->id, 'source_id' => (string) Str::uuid(), 'authorized' => true, 'revision' => new Int64(1), 'expires_at' => $expires];
            $this->authority()->selectCollection('privileged_evidence_v1')->insertOne($row);
            $evidence[] = $row;
        }
        $checkpoint = $this->authority()->selectCollection('accounts')->findOne(['_id' => $this->id]);
        $intake = ['_id' => $this->case, 'target_id' => $this->id, 'person_key' => 'SYN-P-'.$this->id, 'evidence_refs' => $this->refs, 'authorized' => true, 'expires_at' => $expires, 'revision' => new Int64(1),
            'epoch' => new Int64(1), 'authorization' => $checkpoint['authorization'], 'credential_fingerprint' => $checkpoint['credential_fingerprint'],
            'email_fingerprint' => SyntheticRecoveryService::emails($this->db, $this->id),
            'mfa_fingerprint' => SyntheticIdentityRegistry::hash([$this->oldCredential, 1, hash('sha256', $encrypted->getData())]),
            'recipient' => $this->id.'@example.invalid', 'owner_digest' => hash('sha256', 'privileged-owner:'.$this->case.':'.$this->owner)];
        $this->authority()->selectCollection('privileged_intakes_v1')->insertOne($intake);
        $sourceHash = SyntheticIdentityRegistry::hash([$intake, $evidence]);
        for ($i = 0; $i < 2; $i++) {
            $ref = (string) Str::uuid();
            $this->appointments[] = $ref;
            $appointment = ['_id' => $ref, 'principal_id' => (string) Str::uuid(), 'designation_id' => (string) Str::uuid(), 'authorized' => true, 'expires_at' => $expires, 'revision' => new Int64(1)];
            $this->authority()->selectCollection('custodian_appointments_v1')->insertOne($appointment);
            $assertion = (string) Str::uuid();
            $secret = bin2hex(random_bytes(32));
            $this->assertions[] = $assertion;
            $this->proofs[] = $assertion.'.'.$secret;
            $this->authority()->selectCollection('custodian_assertions_v1')->insertOne(['_id' => $assertion, 'case_id' => $this->case, 'appointment_ref' => $ref, 'decision' => 'approve', 'evidence_ref' => $this->refs[2], 'source_hash' => $sourceHash,
                'proof_digest' => hash('sha256', 'custodian:'.$assertion.':'.$secret), 'mfa_at' => $now, 'expires_at' => $expires, 'used' => false]);
        }
    }

    private function csrf(): string
    {
        $r = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($r);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function approve(int $i)
    {
        return $this->withHeader('X-Studentity-Custodian-Proof', $this->proofs[$i])->postJson('/api/v1/admin/recovery-cases/'.$this->case.'/custodian-approvals', [
            'custodianAppointmentRef' => $this->appointments[$i], 'decision' => 'approve', 'evidenceRef' => $this->refs[2], '_token' => $this->csrf()]);
    }

    private function begin()
    {
        return $this->postJson('/api/v1/auth/privileged-recovery-enrollments', ['caseId' => $this->case, 'token' => $this->owner, 'newPassword' => 'synthetic-new-admin-password', '_token' => $this->csrf()]);
    }

    public function test_two_independent_approvals_quarantine_but_do_not_yet_restore_admin(): void
    {
        $this->approve(0)->assertOk()->assertJson(['status' => 'open']);
        self::assertFalse(SyntheticAccountState::emailSafe($this->db, $this->id));
        $this->begin()->assertStatus(409);
        $this->approve(1)->assertOk()->assertJson(['status' => 'approved']);
        self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['kind' => 'system_admin', 'account_state' => 'active']));
        self::assertNotNull($this->db->selectCollection('credentials')->findOne(['_id' => $this->oldCredential, 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_owner_proves_new_mfa_and_sets_password_before_atomic_restoration(): void
    {
        $this->approve(0)->assertOk();
        $this->approve(1)->assertOk();
        $r = $this->begin()->assertOk()->assertJsonStructure(['challengeId', 'provisioningUri']);
        $pin = $this->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $this->case]);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $draft = json_decode($cipher->open($pin['draft'], $cipher->keyId, 'synthetic.privileged.draft.v1:'.$this->case), true);
        $seed = base64_decode($draft['seed'], true);
        $this->postJson('/api/v1/auth/privileged-recovery-completions', ['caseId' => $this->case, 'token' => $this->owner, 'oneTimeCode' => Totp::code($seed, intdiv(time(), 30)), '_token' => $this->csrf()])->assertOk()->assertJson(['accepted' => true]);
        self::assertTrue(SyntheticAccountState::emailSafe($this->db, $this->id));
        $mfa = $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id]);
        self::assertSame(2, $mfa['generation']);
        self::assertNotSame($this->oldCredential, $mfa['credential_id']);
        self::assertNotNull($this->db->selectCollection('credentials')->findOne(['_id' => $this->oldCredential])['invalidated_at']);
        $password = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id, 'credential_type' => 'password', 'invalidated_at' => ['$exists' => false]]);
        self::assertTrue(app('hash')->check('synthetic-new-admin-password', $password['secret_hash']));
        self::assertSame(2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame('closed', $this->db->selectCollection('recovery_cases')->findOne(['_id' => $this->case])['status']);
    }

    public function test_first_approval_blocks_an_existing_mfa_session_and_password_login(): void
    {
        $this->signIn();
        $r = $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => Totp::code($this->oldSeed, intdiv(time(), 30)), '_token' => $this->csrf()])->assertOk();
        $this->cookie($r);
        $this->getJson('/api/v1/me')->assertOk();
        $this->approve(0)->assertOk();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    private function enroll(): string
    {
        $this->approve(0)->assertOk();
        $this->approve(1)->assertOk();
        $this->begin()->assertOk();
        $pin = $this->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $this->case]);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();

        return base64_decode(json_decode($cipher->open($pin['draft'], $cipher->keyId, 'synthetic.privileged.draft.v1:'.$this->case), true)['seed'], true);
    }

    private function finish(string $code)
    {
        return $this->postJson('/api/v1/auth/privileged-recovery-completions', ['caseId' => $this->case, 'token' => $this->owner, 'oneTimeCode' => $code, '_token' => $this->csrf()]);
    }

    public function test_a_revoked_first_custodian_cannot_be_counted_by_the_second_approval(): void
    {
        $this->approve(0)->assertOk();
        $this->authority()->selectCollection('custodian_appointments_v1')->updateOne(['_id' => $this->appointments[0]], ['$set' => ['authorized' => false]]);
        $this->approve(1)->assertForbidden();
    }

    #[DataProvider('badAuthorities')]
    public function test_invalid_or_stale_authorities_cannot_approve(string $kind): void
    {
        switch ($kind) {
            case 'evidence':$this->authority()->selectCollection('privileged_evidence_v1')->updateOne(['_id' => $this->refs[1]], ['$set' => ['authorized' => false]]);
                break;
            case 'upload':$this->authority()->selectCollection('privileged_evidence_v1')->updateOne(['_id' => $this->refs[1]], ['$set' => ['kind' => 'uploaded_document']]);
                break;
            case 'appointment':$this->authority()->selectCollection('custodian_appointments_v1')->updateOne(['_id' => $this->appointments[0]], ['$set' => ['authorized' => false]]);
                break;
            case 'expired':$this->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $this->assertions[0]], ['$set' => ['expires_at' => new UTCDateTime((time() - 60) * 1000)]]);
                break;
            case 'mfa':$this->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $this->assertions[0]], ['$set' => ['mfa_at' => new UTCDateTime((time() - 400) * 1000)]]);
                break;
            case 'future_mfa':$this->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $this->assertions[0]], ['$set' => ['mfa_at' => new UTCDateTime((time() + 100) * 1000)]]);
                break;
            case 'target':$this->authority()->selectCollection('privileged_intakes_v1')->updateOne(['_id' => $this->case], ['$set' => ['target_id' => (string) Str::uuid()]]);
                break;
        }
        self::assertContains($this->approve(0)->status(), [401, 403, 409]);
        self::assertSame(0, $this->db->selectCollection('recovery_cases')->countDocuments(['_id' => $this->case]));
    }

    public static function badAuthorities(): array
    {
        return array_map(fn ($v) => [$v], ['evidence', 'upload', 'appointment', 'expired', 'mfa', 'future_mfa', 'target']);
    }

    #[DataProvider('nonIndependent')]
    public function test_second_appointment_must_have_independent_principal_and_designation(string $field): void
    {
        $first = $this->authority()->selectCollection('custodian_appointments_v1')->findOne(['_id' => $this->appointments[0]]);
        $this->authority()->selectCollection('custodian_appointments_v1')->updateOne(['_id' => $this->appointments[1]], ['$set' => [$field => $first[$field]]]);
        $this->approve(0)->assertOk();
        $this->approve(1)->assertForbidden();
    }

    public static function nonIndependent(): array
    {
        return [['principal_id'], ['designation_id']];
    }

    public function test_replay_and_forged_case_bound_custodian_proofs_are_denied(): void
    {
        $this->approve(0)->assertOk();
        $this->approve(0)->assertUnauthorized();
        $proof = $this->proofs[1];
        $this->proofs[1] = $this->assertions[1].'.'.str_repeat('0', 64);
        $this->approve(1)->assertUnauthorized();
        $this->proofs[1] = $proof;
        $this->approve(1)->assertOk();
    }

    #[DataProvider('staleAfterApproval')]
    public function test_current_authority_and_target_are_rechecked_before_restoration(string $kind): void
    {
        $seed = $this->enroll();
        switch ($kind) {
            case 'appointment':$this->authority()->selectCollection('custodian_appointments_v1')->updateOne(['_id' => $this->appointments[0]], ['$set' => ['authorized' => false]]);
                break;
            case 'evidence':$this->authority()->selectCollection('privileged_evidence_v1')->updateOne(['_id' => $this->refs[1]], ['$set' => ['person_key' => 'SYN-OTHER']]);
                break;
            case 'epoch':$this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$inc' => ['security_epoch' => new Int64(1)]]);
                break;
            case 'history':$this->db->selectCollection('recovery_cases')->updateOne(['_id' => $this->case], ['$set' => ['status' => 'open']]);
                break;
            case 'expired':$this->authority()->selectCollection('privileged_intakes_v1')->updateOne(['_id' => $this->case], ['$set' => ['expires_at' => new UTCDateTime((time() - 60) * 1000)]]);
                break;
            case 'mfa_pin':$this->authority()->selectCollection('mfa_credentials_v1')->updateOne(['_id' => $this->id], ['$inc' => ['generation' => 1]]);
                break;
        }
        self::assertContains($this->finish(Totp::code($seed, intdiv(time(), 30)))->status(), [401, 403, 409, 503]);
        self::assertFalse(SyntheticAccountState::emailSafe($this->db, $this->id));
    }

    public static function staleAfterApproval(): array
    {
        return array_map(fn ($v) => [$v], ['appointment', 'evidence', 'epoch', 'history', 'expired', 'mfa_pin']);
    }

    public function test_wrong_totp_exhaustion_survives_application_case_restore(): void
    {
        $seed = $this->enroll();
        $valid = [];
        for ($i = -1; $i <= 1; $i++) {
            $valid[] = Totp::code($seed, intdiv(time(), 30) + $i);
        }
        $wrong = '000000';
        while (in_array($wrong, $valid, true)) {
            $wrong = str_pad((string) ((int) $wrong + 1), 6, '0', STR_PAD_LEFT);
        }
        $local = $this->db->selectCollection('recovery_cases')->findOne(['_id' => $this->case]);
        for ($i = 0; $i < 5; $i++) {
            $this->finish($wrong)->assertUnauthorized();
            $this->db->selectCollection('recovery_cases')->replaceOne(['_id' => $this->case], (array) $local);
        }
        $status = 200;
        try {
            app(SyntheticPrivilegedRecoveryService::class)->complete($this->case, $this->owner, Totp::code($seed, intdiv(time(), 30)));
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertSame(409, $status);
    }

    public function test_csrf_closed_body_and_cookie_cannot_replace_external_custodian_proof(): void
    {
        $this->postJson('/api/v1/admin/recovery-cases/'.$this->case.'/custodian-approvals', ['custodianAppointmentRef' => $this->appointments[0], 'decision' => 'approve', 'evidenceRef' => $this->refs[2]])->assertStatus(419);
        $this->postJson('/api/v1/admin/recovery-cases/'.$this->case.'/custodian-approvals', ['custodianAppointmentRef' => $this->appointments[0], 'decision' => 'approve', 'evidenceRef' => $this->refs[2], '_token' => $this->csrf()])->assertUnauthorized();
        $this->withHeader('X-Studentity-Custodian-Proof', $this->proofs[0])->postJson('/api/v1/admin/recovery-cases/'.$this->case.'/custodian-approvals', ['custodianAppointmentRef' => $this->appointments[0], 'decision' => 'approve', 'evidenceRef' => $this->refs[2], 'role' => 'system_admin', '_token' => $this->csrf()])->assertStatus(422);
    }

    private function race(array $operations): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $op) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/synthetic-custodian-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true', 'BCRYPT_ROUNDS' => '4']);
                $p->setInput(json_encode($op + ['barrier' => $barrier, 'key' => config('synthetic_m1.mfa_key'), 'case' => $this->case], JSON_THROW_ON_ERROR));
                $p->setTimeout(30);
                $p->start();
                $workers[] = $p;
            }
            $results = [];
            foreach ($workers as $p) {
                $p->wait();
                self::assertSame(0, $p->getExitCode());
                $results[] = json_decode($p->getOutput(), true, 16, JSON_THROW_ON_ERROR)['status'];
            }
            self::assertSame(2, $this->db->selectCollection('custodian_test_barriers')->findOne(['_id' => $barrier])['ready']);
            sort($results);

            return $results;
        } finally {
            foreach ($workers as $p) {
                if ($p->isRunning()) {
                    $p->stop(0);
                }
            }
            $this->db->selectCollection('custodian_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    private function op(int $i): array
    {
        return ['kind' => 'approve', 'proof' => $this->proofs[$i], 'data' => ['custodianAppointmentRef' => $this->appointments[$i], 'decision' => 'approve', 'evidenceRef' => $this->refs[2]]];
    }

    public function test_two_processes_cannot_count_one_custodian_assertion_twice(): void
    {
        self::assertSame([200, 409], $this->race([$this->op(0), $this->op(0)]));
        self::assertCount(1, $this->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $this->case])['approvals']);
    }

    public function test_concurrent_independent_approvals_preserve_quorum_and_support_safe_retry(): void
    {
        self::assertSame([200, 409], $this->race([$this->op(0), $this->op(1)]));
        for ($i = 0; $i < 2; $i++) {
            if (! $this->authority()->selectCollection('custodian_assertions_v1')->findOne(['_id' => $this->assertions[$i]])['used']) {
                $this->approve($i)->assertOk();
            }
        }
        self::assertCount(2, $this->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $this->case])['approvals']);
    }

    public function test_concurrent_enrollment_cannot_replace_the_first_issued_seed(): void
    {
        $this->approve(0)->assertOk();
        $this->approve(1)->assertOk();
        $op = ['kind' => 'begin', 'proof' => $this->owner];
        self::assertSame([200, 409], $this->race([$op, $op]));
        self::assertSame('enrolled', $this->authority()->selectCollection('privileged_recoveries_v1')->findOne(['_id' => $this->case])['state']);
    }

    public function test_concurrent_completion_has_one_epoch_and_one_mfa_generation_winner(): void
    {
        $seed = $this->enroll();
        $op = ['kind' => 'complete', 'proof' => $this->owner, 'code' => Totp::code($seed, intdiv(time(), 30))];
        self::assertSame([200, 409], $this->race([$op, $op]));
        self::assertSame(2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame(2, $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['generation']);
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'credential_type' => 'totp', 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_completion_audit_failure_rolls_back_and_emits_no_secrets(): void
    {
        $seed = $this->enroll();
        $this->app->bind(AccessDecisionAuditRecorder::class, fn () => new class(app('db')->connection('mongodb')->getDatabase()) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === 'privileged_recovery.complete') {
                    throw new SecurityStateUnavailable('synthetic-private-custodian-fault');
                }
                parent::record($context, $scope, $ability, $decision, $correlationId, $session);
            }
        });
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $response = $this->finish(Totp::code($seed, intdiv(time(), 30)))->assertStatus(503);
        $messages[] = $response->getContent();
        self::assertSame(1, $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['generation']);
        self::assertNull($this->db->selectCollection('credentials')->findOne(['_id' => $this->oldCredential])['invalidated_at'] ?? null);
        self::assertFalse(SyntheticAccountState::emailSafe($this->db, $this->id));
        self::assertSame(0, $this->authority()->selectCollection('recovery_mailbox_v1')->countDocuments(['case_id' => $this->case]));
        self::assertSame(0, $this->authority()->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $this->case]));
        foreach ($messages as $message) {
            foreach (['synthetic-private-custodian-fault', $this->owner, Totp::base32($seed), 'synthetic-new-admin-password'] as $secret) {
                self::assertStringNotContainsString($secret, $message);
            }
        }
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
        $this->finish(Totp::code($seed, intdiv(time(), 30)))->assertOk();
    }

    public function test_denial_is_terminal_and_does_not_release_quarantine(): void
    {
        $this->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $this->assertions[0]], ['$set' => ['decision' => 'deny']]);
        $this->withHeader('X-Studentity-Custodian-Proof', $this->proofs[0])->postJson('/api/v1/admin/recovery-cases/'.$this->case.'/custodian-approvals', ['custodianAppointmentRef' => $this->appointments[0], 'decision' => 'deny', 'evidenceRef' => $this->refs[2], '_token' => $this->csrf()])->assertOk()->assertJson(['status' => 'rejected']);
        $this->approve(1)->assertStatus(409);
        $this->begin()->assertStatus(409);
        self::assertFalse(SyntheticAccountState::emailSafe($this->db, $this->id));
    }

    public function test_expiry_during_completion_validation_rolls_back_credentials(): void
    {
        $seed = $this->enroll();
        $base = new UTCDateTime;
        $reads = 0;
        $access = new SyntheticStaffAccess(function () use (&$reads, $base) {
            return new UTCDateTime((int) (string) $base + (++$reads > 15 ? 600000 : 0));
        });
        $service = new SyntheticPrivilegedRecoveryService($access, app(SyntheticMfaCrypto::class));
        $status = 200;
        try {
            $service->complete($this->case, $this->owner, Totp::code($seed, intdiv(time(), 30)));
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertContains($status, [401, 403, 409]);
        self::assertSame(1, $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['generation']);
    }

    public function test_recovered_admin_requires_new_password_and_new_totp_without_auto_login(): void
    {
        $seed = $this->enroll();
        $this->cookie($this->finish(Totp::code($seed, intdiv(time(), 30)))->assertOk());
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertUnauthorized();
        $r = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-new-admin-password', '_token' => $this->csrf()])->assertOk()->assertJson(['mfaPending' => true]);
        $this->cookie($r);
        $this->getJson('/api/v1/me')->assertForbidden();
        $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['challengeId' => $this->oldCredential, 'oneTimeCode' => Totp::code($this->oldSeed, intdiv(time(), 30)), '_token' => $this->csrf()])->assertUnauthorized();
        $r = $this->postJson('/api/v1/auth/sessions/mfa-verifications', ['oneTimeCode' => Totp::code($seed, intdiv(time(), 30) + 1), '_token' => $this->csrf()])->assertOk();
        $this->cookie($r);
        $this->getJson('/api/v1/me')->assertOk();
        self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['kind' => 'system_admin', 'account_state' => 'active']));
    }

    public function test_old_application_credentials_user_and_session_restore_cannot_revive_admin(): void
    {
        $this->signIn();
        $oldCookie = end($this->cookies);
        $oldUser = $this->db->selectCollection('users')->findOne(['_id' => $this->id]);
        $credentials = $this->db->selectCollection('credentials')->find(['user_id' => $this->id])->toArray();
        $oldSession = $this->db->selectCollection('user_sessions')->findOne(['user_id' => $this->id]);
        $seed = $this->enroll();
        $this->finish(Totp::code($seed, intdiv(time(), 30)))->assertOk();
        $oldUser = (array) $oldUser;
        $oldUser['security_epoch'] = new Int64((string) $oldUser['security_epoch']);
        $this->db->selectCollection('users')->replaceOne(['_id' => $this->id], $oldUser);
        $this->db->selectCollection('credentials')->updateMany(['user_id' => $this->id], ['$set' => ['invalidated_at' => new UTCDateTime]]);
        foreach ($credentials as $credential) {
            $this->db->selectCollection('credentials')->replaceOne(['_id' => $credential['_id']], (array) $credential);
        }
        $oldSession = (array) $oldSession;
        $oldSession['security_epoch'] = new Int64((string) $oldSession['security_epoch']);
        $this->db->selectCollection('user_sessions')->replaceOne(['_id' => $oldSession['_id']], $oldSession);
        $this->withCookie('studentity_synthetic_m1', $oldCookie);
        self::assertContains($this->getJson('/api/v1/me')->status(), [401, 409]);
        self::assertFalse((new SyntheticCredentialProvider(app('hash'), AuthenticatedUser::class))->validateCredentials(AuthenticatedUser::find($this->id), ['password' => 'synthetic-password-only']));
        self::assertSame(2, $this->authority()->selectCollection('mfa_credentials_v1')->findOne(['_id' => $this->id])['generation']);
    }

    #[DataProvider('rotations')]
    public function test_rotated_assertion_cannot_be_consumed_by_its_previously_valid_proof(string $field): void
    {
        $access = app(SyntheticStaffAccess::class);
        $service = new SyntheticPrivilegedRecoveryService($access, app(SyntheticMfaCrypto::class), function () use ($field): void {
            $value = $field === 'proof_digest' ? hash('sha256', 'rotated-test-proof') : $this->appointments[1];
            $this->authority()->selectCollection('custodian_assertions_v1')->updateOne(['_id' => $this->assertions[0]], ['$set' => [$field => $value]]);
        });
        $status = 200;
        try {
            $service->approve($this->case, ['custodianAppointmentRef' => $this->appointments[0], 'decision' => 'approve', 'evidenceRef' => $this->refs[2]], $this->proofs[0]);
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertSame(409, $status);
        $row = $this->authority()->selectCollection('custodian_assertions_v1')->findOne(['_id' => $this->assertions[0]]);
        self::assertFalse($row['used']);
        self::assertSame(1, $row['attempts']);
        self::assertSame(0, $this->db->selectCollection('recovery_cases')->countDocuments(['_id' => $this->case]));
        self::assertTrue(SyntheticAccountState::emailSafe($this->db, $this->id));
    }

    public static function rotations(): array
    {
        return [['proof_digest'], ['appointment_ref']];
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->case)) {
                foreach (['privileged_intakes_v1', 'privileged_recoveries_v1'] as $name) {
                    $this->authority()->selectCollection($name)->deleteOne(['_id' => $this->case]);
                }
                $this->authority()->selectCollection('custodian_assertions_v1')->deleteMany(['case_id' => $this->case]);
                foreach ($this->refs as $ref) {
                    $this->authority()->selectCollection('privileged_evidence_v1')->deleteOne(['_id' => $ref]);
                }
                foreach ($this->appointments as $ref) {
                    $this->authority()->selectCollection('custodian_appointments_v1')->deleteOne(['_id' => $ref]);
                }
                $this->authority()->selectCollection('mfa_credentials_v1')->deleteOne(['_id' => $this->id]);
                $this->authority()->selectCollection('recovery_mailbox_v1')->deleteMany(['case_id' => $this->case]);
                $this->authority()->selectCollection('recovery_completion_receipts_v1')->deleteMany(['case_id' => $this->case]);
                $this->db->selectCollection('recovery_cases')->deleteOne(['_id' => $this->case]);
                $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $this->case]);
            }
        } finally {
            parent::tearDown();
        }
    }
}
