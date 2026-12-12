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
use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeService;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticIdentityRegistry;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use App\Infrastructure\SyntheticM1\SyntheticRecoveryService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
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

final class SyntheticM1RecoveryTest extends SyntheticM1TestCase
{
    private array $students = [];

    private array $evidence = [];

    private array $programs = [];

    private array $cases = [];

    private ?string $seed = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $one = (string) Str::uuid();
        $two = (string) Str::uuid();
        $this->programs = [$one, $two];
        $this->authority()->selectCollection('academic_catalogue')->insertOne(['_id' => $this->id, 'programDepartments' => (object) [$one => (string) Str::uuid(), $two => (string) Str::uuid()], 'yearLevels' => [1, 2, 3, 4]]);
    }

    private function authority(): Database
    {
        return new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
    }

    private function csrf(): string
    {
        $r = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($r);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function actor(string $kind = 'coordinator', ?string $program = null): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => $kind], '$unset' => ['system_id' => '']]);
        $set = ['role_name' => $kind, 'permission_set' => (object) ['account.read' => true, 'student.read' => true, 'identity.review' => true, 'admin.duplicates' => true, 'admin.recovery' => true]];
        if ($kind === 'coordinator') {
            $set['program_id'] = $program ?? $this->programs[0];
        }
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => $set]);
        $this->authorizeFixtureState();
        $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->insertOne(['_id' => $this->id, 'state' => 'open', 'generation' => 1, 'expires_at' => new UTCDateTime((time() + 300) * 1000)]);
        $this->signIn();
        $r = $this->postJson('/api/v1/me/mfa-enrollments', ['password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertOk();
        $id = $r->json('challengeId');
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $this->seed = $cipher->open($row['encrypted_secret'], $cipher->keyId, 'synthetic.mfa.enrollment.v1:'.$id.':'.$this->id.':'.hash('sha256', end($this->cookies)));
        $at = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime']->toDateTime()->getTimestamp();
        $this->cookie($this->postJson('/api/v1/me/mfa-enrollments/'.$id.'/confirm', ['oneTimeCode' => Totp::code($this->seed, intdiv($at, 30)), '_token' => $this->csrf()])->assertOk());
    }

    private function student(?string $program = null): string
    {
        $id = (string) Str::uuid();
        $program ??= $this->programs[0];
        $this->students[] = $id;
        $now = new UTCDateTime;
        $this->db->selectCollection('users')->insertOne(['_id' => $id, 'kind' => 'student', 'account_state' => 'provisional', 'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $id), 0, 8)), 'security_epoch' => new Int64(0), 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1, 'academic_identity_verified' => false]);
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        $this->authority()->selectCollection('system_ids_v1')->insertOne(['_id' => $id, 'system_id' => $user['system_id'], 'intent_fingerprint' => hash('sha256', 'fixture:'.$id), 'state' => 'issued', 'revision' => new Int64(1), 'created_at' => $now]);
        $this->db->selectCollection('user_emails')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'email' => $id.'@example.invalid', 'email_normalized' => $id.'@example.invalid', 'is_current' => true, 'is_primary' => true, 'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'credential_type' => 'password', 'secret_hash' => app('hash')->make('synthetic-password-only'), 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('role_grants')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $id, 'role_name' => 'student', 'permission_set' => (object) ['account.read' => true], 'is_active' => true, 'granted_at' => $now, 'schema_version' => 1]);
        $database = app('db')->connection('mongodb')->getDatabase();
        $tx = $database->getManager()->startSession();
        try {
            $tx->startTransaction();
            $state = new SyntheticAccountState($database);
            $state->bootstrap($state->context($id, $tx), $tx);
            app(SyntheticIdentityRegistry::class)->bootstrap($id, $program, $tx);
            $tx->commitTransaction();
        } finally {
            if ($tx->isInTransaction()) {
                $tx->abortTransaction();
            }$tx->endSession();
        }

        return $id;
    }

    private function attest(string $student, ?string $university = null, ?string $person = null, ?string $canonical = null, bool $heightened = false): array
    {
        $subject = $this->authority()->selectCollection('identity_subjects_v1')->findOne(['_id' => $student]);
        $refs = [];
        foreach ($heightened ? ['university_id', 'academic_source', 'heightened_review'] : ['university_id', 'academic_source'] as $kind) {
            $ref = (string) Str::uuid();
            $refs[] = $ref;
            $this->evidence[] = $ref;
            $this->authority()->selectCollection('identity_evidence_v1')->insertOne(['_id' => $ref, 'student_id' => $student, 'program_id' => $subject['program_id'], 'university_id' => $university ?? 'SYN-U-'.$student, 'person_key' => $person ?? 'SYN-P-'.$student, 'kind' => $kind, 'source_id' => (string) Str::uuid(), 'authorized' => true, 'revision' => new Int64(1), 'expires_at' => new UTCDateTime((time() + 600) * 1000), 'year_level' => 1, 'classification' => 'Incoming Freshman', 'canonical_student_id' => $canonical ?? $student]);
        }

        return $refs;
    }

    private function verify(string $student, array $refs, string $decision = 'verified')
    {
        return $this->postJson('/api/v1/students/'.$student.'/identity-verifications', ['decision' => $decision, 'riskTier' => 'standard', 'universityEvidenceRefs' => $refs, '_token' => $this->csrf()]);
    }

    private string $adminCookie;

    private string $target;

    private string $caseId;

    private array $refs = [];

    private string $studentCookie;

    private function setupCase(): void
    {
        $this->actor('system_admin');
        $this->adminCookie = end($this->cookies);
        $this->target = $this->student();
        $this->refs = $this->attest($this->target, heightened: true);
        $this->studentLogin($this->target);
        $this->studentCookie = end($this->cookies);
        $r = $this->postJson('/api/v1/identity/recovery-cases', ['reason' => 'Synthetic lost email', 'evidenceRefs' => $this->refs, '_token' => $this->csrf()])->assertOk();
        $this->caseId = $r->json('id');
    }

    private function studentLogin(string $id): void
    {
        $owner = $this->id;
        $this->id = $id;
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        try {
            $this->signIn();
        } finally {
            $this->id = $owner;
        }
    }

    private function approve(string $decision = 'approve')
    {
        $this->withCookie('studentity_synthetic_m1', $this->adminCookie);

        return $this->postJson('/api/v1/admin/recovery-cases/'.$this->caseId.'/decisions', ['decision' => $decision, 'reason' => 'Synthetic official review', 'evidenceRef' => $this->refs[2], '_token' => $this->csrf()]);
    }

    public function test_registered_recovery_request_and_admin_decision_do_not_change_credentials(): void
    {
        $this->setupCase();
        $before = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->target]);
        $this->approve()->assertOk()->assertJson(['status' => 'approved']);
        self::assertEquals($before, $this->db->selectCollection('credentials')->findOne(['user_id' => $this->target]));
        self::assertSame('provisional', $this->db->selectCollection('users')->findOne(['_id' => $this->target])['account_state']);
    }

    private function replacement(): string
    {
        return 'replacement-'.$this->target.'@example.invalid';
    }

    private function startEmail()
    {
        $this->withCookie('studentity_synthetic_m1', $this->studentCookie);

        return $this->postJson('/api/v1/identity/recovery-cases/'.$this->caseId.'/email-challenges', ['email' => $this->replacement(), '_token' => $this->csrf()]);
    }

    private function mail(string $kind): array
    {
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        foreach ($this->authority()->selectCollection('recovery_mailbox_v1')->find(['case_id' => $this->caseId]) as $row) {
            $data = json_decode($cipher->open($row['ciphertext'], $cipher->keyId, 'synthetic.recovery.mail.v1:'.$row['_id']), true);
            if ($data['kind'] === $kind) {
                return $data;
            }
        }
        self::fail('Missing synthetic mailbox item '.$kind);
    }

    private function confirmEmail(string $code)
    {
        $this->withCookie('studentity_synthetic_m1', $this->studentCookie);

        return $this->postJson('/api/v1/identity/recovery-cases/'.$this->caseId.'/email-verifications', ['oneTimeCode' => $code, '_token' => $this->csrf()]);
    }

    private function complete(string $token, string $password = 'synthetic-new-password')
    {
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();

        return $this->postJson('/api/v1/auth/lost-email-recovery-completions', ['caseId' => $this->caseId, 'token' => $token, 'newPassword' => $password, '_token' => $this->csrf()]);
    }

    private function ready(): string
    {
        $this->setupCase();
        $this->approve()->assertOk();
        $this->startEmail()->assertStatus(202);
        $this->confirmEmail($this->mail('email_otp')['secret'])->assertOk()->assertJson(['accepted' => true]);

        return $this->mail('completion')['secret'];
    }

    public function test_replacement_is_otp_confirmed_then_student_sets_password_without_auto_login(): void
    {
        $token = $this->ready();
        $old = $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true]);
        $this->cookie($this->complete($token)->assertOk()->assertJson(['accepted' => true]));
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $current = $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true]);
        self::assertSame($this->replacement(), $current['email_normalized']);
        self::assertFalse($this->db->selectCollection('user_emails')->findOne(['_id' => $old['_id']])['is_current']);
        $credentials = $this->db->selectCollection('credentials')->find(['user_id' => $this->target, 'invalidated_at' => ['$exists' => false]])->toArray();
        self::assertCount(1, $credentials);
        self::assertTrue(app('hash')->check('synthetic-new-password', $credentials[0]['secret_hash']));
        self::assertSame('provisional', $this->db->selectCollection('users')->findOne(['_id' => $this->target])['account_state']);
        self::assertSame('closed', $this->db->selectCollection('recovery_cases')->findOne(['_id' => $this->caseId])['status']);
        self::assertSame($this->target.'@example.invalid', $this->mail('security_old')['recipient']);
        self::assertSame($this->replacement(), $this->mail('security_new')['recipient']);
        $this->complete($token)->assertStatus(409);
    }

    public function test_selectively_restored_old_email_cannot_be_used_after_completed_recovery(): void
    {
        $token = $this->ready();
        $old = $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true]);
        $this->cookie($this->complete($token)->assertOk());
        $this->db->selectCollection('user_emails')->updateMany(['user_id' => $this->target, 'is_current' => true], ['$set' => ['is_current' => false, 'is_primary' => false]]);
        $this->db->selectCollection('user_emails')->replaceOne(['_id' => $old['_id']], (array) $old);
        $this->cookie($this->get('/sanctum/csrf-cookie')->assertNoContent());
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $old['email_normalized'], 'password' => 'synthetic-new-password', '_token' => $this->csrf()])->assertUnauthorized();
        $r = app(SyntheticAuthChallengeService::class)->start($old['email_normalized'], 'login');
        $row = $this->authority()->selectCollection('authentication_mailbox_v1')->findOne(['_id' => $r['challengeId']]);
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $mail = json_decode($cipher->open($row['ciphertext'], $cipher->keyId, 'synthetic.auth.mail.v1:'.$row['_id']), true);
        self::assertFalse($mail['deliverable']);
        $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $r['challengeId']]);
        $this->authority()->selectCollection('authentication_challenges_v1')->deleteOne(['_id' => $r['challengeId']]);
        $this->authority()->selectCollection('authentication_mailbox_v1')->deleteOne(['_id' => $r['challengeId']]);
    }

    public function test_changed_but_internally_consistent_evidence_cannot_replace_approved_corroboration(): void
    {
        $this->setupCase();
        $this->approve()->assertOk();
        foreach ($this->refs as $ref) {
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $ref], ['$set' => ['person_key' => 'SYN-CHANGED', 'university_id' => 'SYN-CHANGED'], '$inc' => ['revision' => new Int64(1)]]);
        }
        $this->startEmail()->assertStatus(409);
    }

    #[DataProvider('badEvidence')]
    public function test_unapproved_or_insufficient_official_evidence_cannot_authorize_recovery(string $change): void
    {
        $this->setupCase();
        if ($change === 'missing') {
            $this->authority()->selectCollection('identity_evidence_v1')->deleteOne(['_id' => $this->refs[0]]);
        } else {
            $set = match ($change) {
                'revoked' => ['authorized' => false],
                'expired' => ['expires_at' => new UTCDateTime((time() - 30) * 1000)],
                'upload' => ['kind' => 'uploaded_document'],
                'person' => ['person_key' => 'SYN-OTHER-PERSON'],
                'program' => ['program_id' => $this->programs[1]],
                'heightened' => ['kind' => 'cor'],
            };
            $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $this->refs[$change === 'heightened' ? 2 : 0]], ['$set' => $set]);
        }
        $this->approve()->assertStatus(422);
        self::assertSame('open', $this->db->selectCollection('recovery_cases')->findOne(['_id' => $this->caseId])['status']);
    }

    public static function badEvidence(): array
    {
        return array_map(fn ($v) => [$v], ['missing', 'revoked', 'expired', 'upload', 'person', 'program', 'heightened']);
    }

    public function test_proofs_are_one_use_and_wrong_guesses_survive_application_restore(): void
    {
        $this->setupCase();
        $this->approve()->assertOk();
        $this->startEmail()->assertStatus(202);
        $good = $this->mail('email_otp')['secret'];
        $local = $this->db->selectCollection('recovery_cases')->findOne(['_id' => $this->caseId]);
        $bad = $good === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) {
            $this->confirmEmail($bad)->assertUnauthorized();
            $this->db->selectCollection('recovery_cases')->replaceOne(['_id' => $this->caseId], (array) $local);
        }
        $this->confirmEmail($good)->assertStatus(409);
        $this->startEmail()->assertStatus(409);
    }

    #[DataProvider('staleState')]
    public function test_changed_state_after_approval_denies_completion(string $change): void
    {
        $token = $this->ready();
        switch ($change) {
            case 'expired': $this->authority()->selectCollection('lost_email_recoveries_v1')->updateOne(['_id' => $this->caseId], ['$set' => ['expires_at' => new UTCDateTime((time() - 30) * 1000)]]);
                break;
            case 'evidence': $this->authority()->selectCollection('identity_evidence_v1')->updateOne(['_id' => $this->refs[0]], ['$set' => ['authorized' => false]]);
                break;
            case 'admin': $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => false]]);
                break;
            case 'session': $this->authority()->selectCollection('sessions')->updateOne(['_id' => hash('sha256', $this->adminCookie)], ['$set' => ['revoked' => true]]);
                break;
            case 'epoch': $this->db->selectCollection('users')->updateOne(['_id' => $this->target], ['$inc' => ['security_epoch' => new Int64(1)]]);
                break;
            case 'conflict': $this->authority()->selectCollection('identity_subjects_v1')->updateOne(['_id' => $this->target], ['$set' => ['blocked' => true]]);
                break;
            case 'case_restore': $this->db->selectCollection('recovery_cases')->updateOne(['_id' => $this->caseId], ['$set' => ['status' => 'open']]);
                break;
        }
        $r = $this->complete($token);
        self::assertContains($r->status(), [401, 403, 409, 422, 503]);
        self::assertSame($this->target.'@example.invalid', $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true])['email_normalized']);
    }

    public static function staleState(): array
    {
        return array_map(fn ($v) => [$v], ['expired', 'evidence', 'admin', 'session', 'epoch', 'conflict', 'case_restore']);
    }

    public function test_rejected_case_and_another_student_cannot_start_replacement_proof(): void
    {
        $this->setupCase();
        $this->approve('deny')->assertOk()->assertJson(['status' => 'rejected']);
        $this->startEmail()->assertStatus(409);
        $other = $this->student();
        $this->studentLogin($other);
        $this->studentCookie = end($this->cookies);
        $this->startEmail()->assertForbidden();
    }

    public function test_csrf_closed_input_and_staff_recovery_are_denied(): void
    {
        $this->setupCase();
        $this->withCookie('studentity_synthetic_m1', $this->studentCookie);
        $this->postJson('/api/v1/identity/recovery-cases', ['reason' => 'Synthetic'])->assertStatus(419);
        $this->postJson('/api/v1/identity/recovery-cases', ['reason' => 'Synthetic', 'targetUserId' => $this->id, '_token' => $this->csrf()])->assertStatus(422);
        $this->withCookie('studentity_synthetic_m1', $this->adminCookie);
        $this->postJson('/api/v1/identity/recovery-cases', ['reason' => 'Synthetic', '_token' => $this->csrf()])->assertForbidden();
    }

    public function test_inactive_student_can_request_without_becoming_active(): void
    {
        $this->actor('system_admin');
        $this->adminCookie = end($this->cookies);
        $this->target = $this->student();
        $this->refs = $this->attest($this->target, heightened: true);
        $this->db->selectCollection('users')->updateOne(['_id' => $this->target], ['$set' => ['account_state' => 'graduated']]);
        $tx = app('db')->connection('mongodb')->getDatabase()->getManager()->startSession();
        $tx->startTransaction();
        $context = (new SyntheticAccountState(app('db')->connection('mongodb')->getDatabase()))->context($this->target, $tx);
        app(SyntheticStaffAccess::class)->authority()->selectCollection('accounts')->updateOne(['_id' => $this->target], ['$set' => ['authorization' => $context->authorizationDigest()]], ['session' => $tx]);
        $tx->commitTransaction();
        $tx->endSession();
        $this->studentLogin($this->target);
        $this->studentCookie = end($this->cookies);
        $r = $this->postJson('/api/v1/identity/recovery-cases', ['reason' => 'Synthetic', 'evidenceRefs' => $this->refs, '_token' => $this->csrf()])->assertOk();
        $this->caseId = $r->json('id');
        $this->approve()->assertOk();
        $this->startEmail()->assertStatus(202);
        $this->confirmEmail($this->mail('email_otp')['secret'])->assertOk();
        $this->complete($this->mail('completion')['secret'])->assertOk();
        self::assertSame('graduated', $this->db->selectCollection('users')->findOne(['_id' => $this->target])['account_state']);
    }

    private function race(array $operations): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $operation) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-recovery-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true', 'BCRYPT_ROUNDS' => '4']);
                $worker->setInput(json_encode($operation + ['namespace' => $this->id, 'barrier' => $barrier, 'key' => config('synthetic_m1.authentication_key'), 'case' => $this->caseId, 'actor' => $this->id, 'digest' => hash('sha256', $this->adminCookie)], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $results[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR)['status'];
            }
            self::assertSame(2, $this->db->selectCollection('recovery_test_barriers')->findOne(['_id' => $barrier])['ready']);
            sort($results);

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('recovery_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public function test_two_processes_cannot_apply_opposing_recovery_decisions(): void
    {
        $this->setupCase();
        $data = ['reason' => 'Synthetic review', 'evidenceRef' => $this->refs[2]];
        self::assertSame([200, 409], $this->race([
            ['kind' => 'decide', 'data' => $data + ['decision' => 'approve']],
            ['kind' => 'decide', 'data' => $data + ['decision' => 'deny']],
        ]));
    }

    public function test_two_processes_cannot_consume_one_recovery_completion_twice(): void
    {
        $token = $this->ready();
        self::assertSame([200, 409], $this->race([['kind' => 'complete', 'token' => $token], ['kind' => 'complete', 'token' => $token]]));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->target, 'invalidated_at' => ['$exists' => false]]));
        self::assertSame(1, $this->db->selectCollection('user_emails')->countDocuments(['user_id' => $this->target, 'is_current' => true]));
    }

    public function test_two_processes_cannot_confirm_one_replacement_email_twice(): void
    {
        $this->setupCase();
        $this->approve()->assertOk();
        $this->startEmail()->assertStatus(202);
        $op = ['kind' => 'confirm', 'token' => $this->mail('email_otp')['secret'], 'actor' => $this->target, 'digest' => hash('sha256', $this->studentCookie)];
        self::assertSame([200, 409], $this->race([$op, $op]));
        self::assertSame('password', $this->authority()->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $this->caseId])['phase']);
        self::assertSame(0, $this->authority()->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $this->caseId]));
    }

    public function test_password_reset_and_recovery_cannot_both_replace_one_account_revision(): void
    {
        $token = $this->ready();
        app(SyntheticAuthChallengeService::class)->start($this->target.'@example.invalid', 'reset');
        $row = $this->db->selectCollection('auth_challenges')->findOne(['user_id' => $this->target, 'purpose' => 'synthetic.auth.reset.v1']);
        $mail = $this->authority()->selectCollection('authentication_mailbox_v1')->findOne(['_id' => $row['_id']]);
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $reset = json_decode($cipher->open($mail['ciphertext'], $cipher->keyId, 'synthetic.auth.mail.v1:'.$row['_id']), true)['secret'];
        $results = $this->race([['kind' => 'complete', 'token' => $token], ['kind' => 'reset', 'token' => $reset]]);
        self::assertSame(200, $results[0]);
        self::assertContains($results[1], [401, 409]);
        $this->authority()->selectCollection('authentication_challenges_v1')->deleteOne(['_id' => $row['_id']]);
        $this->authority()->selectCollection('authentication_mailbox_v1')->deleteOne(['_id' => $row['_id']]);
    }

    private function faultAudit(string $ability): void
    {
        $this->app->bind(AccessDecisionAuditRecorder::class, fn () => new class($ability) extends AccessDecisionAuditRecorder
        {
            public function __construct(private string $ability)
            {
                parent::__construct(app('db')->connection('mongodb')->getDatabase());
            }

            public function record(?AuthorizationContext $context, ResourceScope $resource, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === $this->ability) {
                    throw new SecurityStateUnavailable('synthetic-private-recovery-fault');
                } parent::record($context, $resource, $ability, $decision, $correlationId, $session);
            }
        });
    }

    public function test_audit_failure_rolls_back_completion_and_allows_same_proof_retry(): void
    {
        $token = $this->ready();
        $before = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->target]);
        $this->faultAudit('recovery.complete');
        self::assertSame(0, $this->authority()->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $this->caseId]));
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $r = $this->complete($token)->assertStatus(503);
        $messages[] = $r->getContent();
        self::assertSame($this->target.'@example.invalid', $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true])['email_normalized']);
        self::assertEquals($before, $this->db->selectCollection('credentials')->findOne(['_id' => $before['_id']]));
        self::assertSame('password', $this->authority()->selectCollection('lost_email_recoveries_v1')->findOne(['_id' => $this->caseId])['phase']);
        self::assertSame(0, $this->authority()->selectCollection('recovery_completion_receipts_v1')->countDocuments(['case_id' => $this->caseId]));
        foreach ($messages as $message) {
            self::assertStringNotContainsString('synthetic-private-recovery-fault', $message);
            self::assertStringNotContainsString($token, $message);
        }
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
        $this->complete($token)->assertOk();
    }

    public function test_replacement_address_claimed_after_otp_blocks_completion_without_overwriting_owner(): void
    {
        $token = $this->ready();
        $other = $this->student();
        $this->db->selectCollection('user_emails')->updateOne(['user_id' => $other], ['$set' => ['email' => $this->replacement(), 'email_normalized' => $this->replacement()]]);
        $this->complete($token)->assertStatus(409);
        self::assertSame($other, $this->db->selectCollection('user_emails')->findOne(['email_normalized' => $this->replacement(), 'is_current' => true])['user_id']);
    }

    public function test_recovery_expiring_after_validation_cannot_commit_new_credentials(): void
    {
        $token = $this->ready();
        $base = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime'];
        $reads = 0;
        $access = new SyntheticStaffAccess(function () use (&$reads, $base) {
            return new UTCDateTime((int) (string) $base + (++$reads > 3 ? 360000 : 0));
        });
        $service = new SyntheticRecoveryService($access, new SyntheticIdentityRegistry($access), app(SyntheticAuthCrypto::class));
        $status = 200;
        try {
            $service->complete($this->caseId, $token, 'synthetic-late-password');
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertSame(409, $status);
        self::assertSame($this->target.'@example.invalid', $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true])['email_normalized']);
    }

    public function test_admin_logout_between_snapshot_check_and_recovery_commit_cannot_authorize(): void
    {
        $token = $this->ready();
        $base = iterator_to_array($this->db->command(['hello' => 1]), false)[0]['localTime'];
        $reads = 0;
        $access = new SyntheticStaffAccess(function () use (&$reads, $base) {
            if (++$reads === 2) {
                $this->authority()->selectCollection('sessions')->updateOne(['_id' => hash('sha256', $this->adminCookie)], ['$set' => ['revoked' => true]]);
            }

            return $base;
        });
        $service = new SyntheticRecoveryService($access, new SyntheticIdentityRegistry($access), app(SyntheticAuthCrypto::class));
        $status = 200;
        try {
            $service->complete($this->caseId, $token, 'synthetic-revoked-admin-password');
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertContains($status, [401, 409]);
        self::assertSame($this->target.'@example.invalid', $this->db->selectCollection('user_emails')->findOne(['user_id' => $this->target, 'is_current' => true])['email_normalized']);
    }

    public function test_new_login_works_and_old_email_password_and_session_are_obsolete(): void
    {
        $token = $this->ready();
        app(SyntheticAuthChallengeService::class)->start($this->target.'@example.invalid', 'reset');
        $proof = $this->db->selectCollection('auth_challenges')->findOne(['user_id' => $this->target, 'purpose' => 'synthetic.auth.reset.v1']);
        $this->cookie($this->complete($token)->assertOk());
        $this->withCookie('studentity_synthetic_m1', $this->studentCookie);
        self::assertContains($this->getJson('/api/v1/me')->status(), [401, 409]);
        unset($this->defaultCookies['studentity_synthetic_m1']);
        app('auth')->forgetGuards();
        app('session')->forgetDrivers();
        $this->csrf();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->target.'@example.invalid', 'password' => 'synthetic-new-password', '_token' => $this->csrf()])->assertUnauthorized();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->replacement(), 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertUnauthorized();
        $r = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->replacement(), 'password' => 'synthetic-new-password', '_token' => $this->csrf()])->assertOk();
        $this->cookie($r);
        $this->getJson('/api/v1/me')->assertOk()->assertJson(['id' => $this->target]);
        self::assertNotNull($this->db->selectCollection('auth_challenges')->findOne(['_id' => $proof['_id']])['consumed_at']);
        self::assertSame('consumed', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $proof['_id']])['state']);
        $this->authority()->selectCollection('authentication_challenges_v1')->deleteOne(['_id' => $proof['_id']]);
        $this->authority()->selectCollection('authentication_mailbox_v1')->deleteOne(['_id' => $proof['_id']]);
    }

    public function test_wrong_otp_and_unauthorized_recovery_decision_have_closed_durable_deny_audits(): void
    {
        $this->setupCase();
        $this->approve()->assertOk();
        $this->startEmail()->assertStatus(202);
        $filter = ['actor_user_id' => $this->target, 'action' => 'authentication.decision', 'event_redacted.allowed' => false];
        $before = $this->db->selectCollection('audit_events')->countDocuments($filter);
        $good = $this->mail('email_otp')['secret'];
        $bad = $good === '111111' ? '222222' : '111111';
        $this->confirmEmail($bad)->assertUnauthorized();
        $this->postJson('/api/v1/admin/recovery-cases/'.$this->caseId.'/decisions', ['decision' => 'approve', 'reason' => 'synthetic-private-deny-reason', 'evidenceRef' => $this->refs[2], '_token' => $this->csrf()])->assertForbidden();
        $after = $this->db->selectCollection('audit_events')->countDocuments($filter);
        self::assertSame($before + 2, $after);
        foreach ($this->db->selectCollection('audit_events')->find($filter) as $row) {
            self::assertSame(['allowed' => false], (array) $row['event_redacted']);
            $wire = json_encode($row);
            self::assertStringNotContainsString($bad, $wire);
            self::assertStringNotContainsString('synthetic-private-deny-reason', $wire);
            self::assertStringNotContainsString($this->refs[2], $wire);
        }
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                foreach ($this->students as $target) {
                    foreach ($this->authority()->selectCollection('lost_email_recoveries_v1')->find(['user_id' => $target]) as $case) {
                        $this->db->selectCollection('recovery_cases')->deleteOne(['_id' => $case['_id']]);
                        $this->authority()->selectCollection('recovery_mailbox_v1')->deleteMany(['case_id' => $case['_id']]);
                        $this->authority()->selectCollection('recovery_completion_receipts_v1')->deleteMany(['case_id' => $case['_id']]);
                        $this->authority()->selectCollection('lost_email_recoveries_v1')->deleteOne(['_id' => $case['_id']]);
                        $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $case['_id']]);
                    }
                    $this->authority()->selectCollection('sessions')->deleteMany(['user' => $target]);
                }
                foreach ($this->students as $id) {
                    foreach (['identity_verifications', 'program_assignments', 'student_identifiers'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['student_id' => $id]);
                    }
                    foreach (['credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['user_id' => $id]);
                    }
                    $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
                    foreach (['identity_subjects_v1', 'accounts', 'system_ids_v1'] as $name) {
                        $this->authority()->selectCollection($name)->deleteOne(['_id' => $id]);
                    }
                    $this->authority()->selectCollection('identity_claims_v1')->deleteMany(['canonical_id' => $id]);
                    $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $id]);
                }
                foreach ($this->evidence as $id) {
                    $this->authority()->selectCollection('identity_evidence_v1')->deleteOne(['_id' => $id]);
                }
                foreach ($this->authority()->selectCollection('identity_cases_v1')->find(['members' => ['$in' => $this->students]]) as $case) {
                    $this->cases[] = $case['_id'];
                    $this->db->selectCollection('duplicate_cases')->deleteOne(['_id' => $case['_id']]);
                    $this->authority()->selectCollection('identity_previews_v1')->deleteMany(['case_id' => $case['_id']]);
                }
                foreach ($this->cases as $id) {
                    $this->authority()->selectCollection('identity_cases_v1')->deleteOne(['_id' => $id]);
                }
                foreach ($this->db->selectCollection('auth_challenges')->find(['user_id' => $this->id, 'purpose' => 'synthetic.mfa.enrollment.v1']) as $row) {
                    $this->authority()->selectCollection('mfa_enrollments_v1')->deleteOne(['_id' => $row['_id']]);
                }
                $this->db->selectCollection('auth_challenges')->deleteMany(['user_id' => $this->id]);
                foreach (['mfa_credentials_v1', 'mfa_bootstrap_permits_v1', 'academic_catalogue'] as $name) {
                    $this->authority()->selectCollection($name)->deleteOne(['_id' => $this->id]);
                }
                $this->authority()->selectCollection('mfa_attempt_limits_v1')->deleteMany(['_id' => ['$regex' => '^mfa:'.preg_quote($this->id, '/').':']]);
                $this->authority()->selectCollection('identity_decisions_v1')->deleteMany(['student_id' => ['$in' => $this->students]]);
            }
        } finally {
            parent::tearDown();
        }
    }
}
