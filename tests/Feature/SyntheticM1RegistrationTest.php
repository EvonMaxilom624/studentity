<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identifiers\SystemIdAllocation;
use App\Domain\Identifiers\SystemIdIssuer;
use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticNoticeVersions;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationCrypto;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Driver\Session;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1RegistrationTest extends SyntheticM1TestCase
{
    private array $registrations = [];

    private array $input;

    private $authority;

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.registration_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->authority = (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.authority'));
        $program = (string) Str::uuid();
        $department = (string) Str::uuid();
        $this->authority->selectCollection('academic_catalogue')->insertOne(['_id' => $this->id, 'programDepartments' => (object) [$program => $department], 'yearLevels' => [1, 2, 3, 4]]);
        foreach (['privacy_notice', 'terms'] as $kind) {
            $version = (string) Str::uuid();
            $hash = hash('sha256', 'SYNTHETIC NOTICE '.$kind.$this->id, true);
            $this->db->selectCollection('official_notice_versions')->insertOne(['_id' => $version, 'document_kind' => $kind, 'version_label' => $this->id,
                'content_hash' => new Binary($hash), 'effective_at' => new UTCDateTime((time() - 10) * 1000), 'approval_id' => (string) Str::uuid(),
                'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1]);
            $this->authority->selectCollection('notices')->insertOne(['_id' => $this->id.':'.$kind, 'version_id' => $version, 'content_hash' => bin2hex($hash), 'metadata_hash' => SyntheticNoticeVersions::metadataHash($this->db->selectCollection('official_notice_versions')->findOne(['_id' => $version])), 'fixture_owner' => $this->id]);
        }
        $this->input = ['email' => 'registration-'.$this->id.'@example.invalid', 'password' => 'synthetic-registration-password', 'programId' => $program,
            'departmentId' => $department, 'yearLevel' => 1, 'classification' => 'Incoming Freshman', 'termsVersion' => $this->id, 'noticeVersion' => $this->id, 'acknowledged' => true];
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->authority)) {
                $this->authority->selectCollection('academic_catalogue')->deleteOne(['_id' => $this->id]);
                foreach ($this->registrations as $id) {
                    foreach ($this->db->selectCollection('user_sessions')->find(['user_id' => $id]) as $session) {
                        $digest = bin2hex($session['session_digest']->getData());
                        $this->authority->selectCollection('sessions')->deleteOne(['_id' => $digest]);
                        (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.sessions'))->selectCollection('envelopes_v1')->deleteOne(['_id' => $digest]);
                    }
                    $this->authority->selectCollection('accounts')->deleteOne(['_id' => $id]);
                    $this->authority->selectCollection('identity_subjects_v1')->deleteOne(['_id' => $id]);
                    foreach (['user_emails', 'credentials', 'role_grants', 'notice_acknowledgments', 'user_sessions'] as $name) {
                        $this->db->selectCollection($name)->deleteMany(['user_id' => $id]);
                    }
                    $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
                    $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $id]);
                    $this->db->selectCollection('audit_events')->deleteMany(['target_id' => $id]);
                    $this->authority->selectCollection('system_ids_v1')->deleteOne(['_id' => $id]);
                    $this->authority->selectCollection('registration_mailbox_v1')->deleteOne(['_id' => $id]);
                }
                foreach (['registration-start', 'registration-verify'] as $kind) {
                    $this->db->selectCollection('login_limits')->deleteOne(['_id' => $kind.':'.$this->id.':'.hash('sha256', '127.0.0.1')]);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function csrf(): string
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $id = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.sessions'))->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $id)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function begin(): array
    {
        $token = $this->csrf();
        $response = $this->postJson('/api/v1/auth/registrations', $this->input + ['_token' => $token]);
        if ($response->getStatusCode() === 500 && $response->exception) {
            throw $response->exception;
        }
        $response->assertOk();
        $id = $response->json('challengeId');
        $this->registrations[] = $id;
        $response->assertJsonMissingPath('oneTimeCode')->assertJsonMissingPath('password');

        return [$id, $token];
    }

    private function code(string $id): string
    {
        $row = $this->authority->selectCollection('registration_mailbox_v1')->findOne(['_id' => $id]);
        $crypto = app(SyntheticRegistrationCrypto::class);
        $message = json_decode($crypto->cipher()->open($row['ciphertext'], $crypto->cipher()->keyId, 'synthetic.registration.mailbox.v1:'.$id), true);

        return $message['oneTimeCode'];
    }

    public function test_start_creates_only_an_encrypted_challenge_and_no_account_or_id(): void
    {
        [$id] = $this->begin();
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        self::assertInstanceOf(Binary::class, $row['token_digest']);
        self::assertInstanceOf(Binary::class, $row['registration_payload']);
        self::assertFalse(isset($row['password']) || isset($row['oneTimeCode']));
    }

    public function test_email_verification_atomically_provisions_a_provisional_student_and_rejects_replay(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $body = ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token];
        $response = $this->postJson('/api/v1/auth/email-verifications', $body)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('accountState', 'provisional');
        self::assertMatchesRegularExpression('/^STY-[0-9]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/D', $response->json('systemId'));
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        self::assertSame(1, $user['provisional_academic']['year_level']);
        self::assertFalse($user['academic_identity_verified']);
        self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $id]));
        self::assertSame(1, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $id, 'role_name' => 'student']));
        $this->postJson('/api/v1/auth/email-verifications', $body)->assertStatus(409);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_wrong_and_expired_codes_never_issue_an_id(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $bad = $code === '000000' ? '000001' : '000000';
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $bad, '_token' => $token])->assertStatus(409);
        self::assertSame(1, $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['attempts']);
        $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertStatus(409);
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
    }

    public function test_audit_failure_rolls_back_all_provisioning_and_retry_uses_original_reservation(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $original = app(AccessDecisionAuditRecorder::class);
        $logs = new TestHandler;
        Log::swap(new \Illuminate\Log\Logger(new Logger('synthetic-registration', [$logs])));
        $this->app->instance(AccessDecisionAuditRecorder::class, new class($this->db) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                throw new \RuntimeException('synthetic-private-registration-audit-error');
            }
        });
        $body = ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token];
        $response = $this->postJson('/api/v1/auth/email-verifications', $body)->assertStatus(500);
        self::assertStringNotContainsString('synthetic-private-registration-audit-error', $response->getContent());
        self::assertNotEmpty($logs->getRecords());
        foreach ($logs->getRecords() as $record) {
            self::assertContains($record->message, ['Studentity request failed', 'Synthetic registration rejection audit unavailable.']);
            foreach ($record->context as $key => $value) {
                self::assertContains($key, ['code', 'status', 'correlationId', 'exception_type']);
                self::assertTrue(is_string($value) || is_int($value));
                self::assertFalse(in_array($value, [$code, $this->input['password'], config('synthetic_m1.registration_key'), 'synthetic-private-registration-audit-error'], true));
            }
        }

        foreach (['user_emails', 'credentials', 'role_grants', 'notice_acknowledgments'] as $name) {
            self::assertSame(0, $this->db->selectCollection($name)->countDocuments(['user_id' => $id]));
        }
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
        $reserved = $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]);
        self::assertSame('reserved', $reserved['state']);
        $this->app->instance(AccessDecisionAuditRecorder::class, $original);
        $this->postJson('/api/v1/auth/email-verifications', $body)->assertOk()->assertJsonPath('systemId', $reserved['system_id']);
    }

    public function test_duplicate_verified_email_cannot_create_a_second_identity(): void
    {
        [$first,$token] = $this->begin();
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $first, 'oneTimeCode' => $this->code($first), '_token' => $token])->assertOk();
        [$second,$token] = $this->begin();
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $second, 'oneTimeCode' => $this->code($second), '_token' => $token])->assertStatus(409);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $second]));
        self::assertSame(1, $this->db->selectCollection('user_emails')->countDocuments(['email_normalized' => $this->input['email'], 'is_current' => true]));
        self::assertSame('issued', $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $first])['state']);
        self::assertSame('reserved', $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $second])['state']);
    }

    public function test_unapproved_notice_real_email_and_forged_academic_scope_are_rejected_before_challenge_creation(): void
    {
        $token = $this->csrf();
        foreach ([['email' => 'someone@gmail.com'], ['programId' => (string) Str::uuid()], ['acknowledged' => false], ['kind' => 'system_admin']] as $bad) {
            $this->postJson('/api/v1/auth/registrations', array_replace($this->input, $bad) + ['_token' => $token])->assertStatus(422);
        }
        $bad = $this->input;
        $bad['termsVersion'] = 'unapproved';
        $this->postJson('/api/v1/auth/registrations', $bad + ['_token' => $token])->assertStatus(409);
    }

    public function test_notice_change_before_verification_preserves_pending_state(): void
    {
        [$id,$token] = $this->begin();
        $this->authority->selectCollection('notices')->updateOne(['_id' => $this->id.':terms'], ['$set' => ['content_hash' => str_repeat('a', 64)]]);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $this->code($id), '_token' => $token])->assertStatus(409);
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
    }

    public static function classifications(): iterable
    {
        foreach (['Incoming Freshman', 'Continuing/Regular', 'Transferee', 'Returning/Readmission', 'Shiftee', 'Second-Course'] as $value) {
            yield $value => [$value];
        }
    }

    #[DataProvider('classifications')]
    public function test_all_six_classifications_remain_provisional(string $classification): void
    {
        $this->input['classification'] = $classification;
        [$id,$token] = $this->begin();
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $this->code($id), '_token' => $token])->assertOk();
        $user = $this->db->selectCollection('users')->findOne(['_id' => $id]);
        self::assertSame($classification, $user['provisional_academic']['classification']);
        self::assertFalse($user['academic_identity_verified']);
        self::assertSame(0, $this->db->selectCollection('processing_consents')->countDocuments(['user_id' => $id]));
    }

    public function test_two_verified_challenge_consumers_commit_exactly_one_identity(): void
    {
        [$id] = $this->begin();
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/synthetic-registration-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
                $process->setInput(json_encode(['challengeId' => $id, 'oneTimeCode' => $this->code($id), 'key' => config('synthetic_m1.registration_key'), 'namespace' => $this->id, 'barrier' => $barrier], JSON_THROW_ON_ERROR));
                $process->setTimeout(20);
                $process->start();
                $workers[] = $process;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $statuses[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR)['status'];
            }
            sort($statuses);
            self::assertSame([200, 409], $statuses);
            self::assertSame(2, $this->db->selectCollection('registration_test_barriers')->findOne(['_id' => $barrier])['ready']);
            self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['_id' => $id]));
            self::assertSame(1, $this->db->selectCollection('user_emails')->countDocuments(['user_id' => $id]));
            self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $id]));
            self::assertSame(1, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $id]));
            self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $id]));
            self::assertSame('issued', $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id])['state']);
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('registration_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public function test_dedicated_key_missing_fails_closed_and_purpose_substitution_cannot_verify(): void
    {
        $token = $this->csrf();
        $key = config('synthetic_m1.registration_key');
        config(['synthetic_m1.registration_key' => null]);
        $this->postJson('/api/v1/auth/registrations', $this->input + ['_token' => $token])->assertStatus(503);
        config(['synthetic_m1.registration_key' => $key]);
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['purpose' => 'login']]);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertStatus(409);
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
    }

    public function test_restored_pending_challenge_cannot_reissue_an_already_issued_identity(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $body = ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token];
        $this->postJson('/api/v1/auth/email-verifications', $body)->assertOk();
        $original = $this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id])['system_id'];
        $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
        $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$unset' => ['consumed_at' => '']]);
        $this->postJson('/api/v1/auth/email-verifications', $body)->assertStatus(409);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertSame($original, app(SystemIdIssuer::class)->lookup($id)->systemId);
    }

    public function test_attempt_limit_cannot_be_bypassed_by_a_correct_code_after_exhaustion(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $wrong = $code === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $wrong, '_token' => $token])->assertStatus(409);
        }
        self::assertSame(5, $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['attempts']);
        $this->expectException(HttpException::class);
        try {
            app(SyntheticRegistrationService::class)->verify($id, $code);
        } finally {
            self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
        }
    }

    public function test_tampered_encrypted_payload_is_rejected_without_consumption_or_issuance(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $bytes = $row['registration_payload']->getData();
        $bytes[30] = chr(ord($bytes[30]) ^ 1);
        $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['registration_payload' => new Binary($bytes)]]);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertStatus(409);
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
    }

    public function test_registration_and_confirmation_require_real_csrf_and_do_not_return_secrets(): void
    {
        $this->postJson('/api/v1/auth/registrations', $this->input)->assertStatus(419);
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code])->assertStatus(419);
        $response = $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertOk();
        foreach ([$code, $this->input['password'], config('synthetic_m1.registration_key')] as $secret) {
            self::assertStringNotContainsString($secret, $response->getContent());
        }
        $login = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->input['email'], 'password' => $this->input['password'], '_token' => $token])->assertOk()->assertJsonPath('authenticated', true);
        $this->cookie($login);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $id)->assertJsonPath('accountState', 'provisional');
    }

    public function test_competing_challenges_for_one_email_do_not_leave_an_orphan_identity(): void
    {
        [$first] = $this->begin();
        [$second] = $this->begin();
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ([$first, $second] as $id) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/synthetic-registration-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
                $process->setInput(json_encode(['challengeId' => $id, 'oneTimeCode' => $this->code($id), 'key' => config('synthetic_m1.registration_key'), 'namespace' => $this->id, 'barrier' => $barrier], JSON_THROW_ON_ERROR));
                $process->setTimeout(20);
                $process->start();
                $workers[] = $process;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $statuses[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR)['status'];
            }
            sort($statuses);
            self::assertSame([200, 409], $statuses);
            self::assertSame(2, $this->db->selectCollection('registration_test_barriers')->findOne(['_id' => $barrier])['ready']);
            self::assertSame(1, $this->db->selectCollection('users')->countDocuments(['_id' => ['$in' => [$first, $second]]]));
            self::assertSame(1, $this->db->selectCollection('user_emails')->countDocuments(['email_normalized' => $this->input['email'], 'is_current' => true]));
            self::assertSame(1, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => ['$in' => [$first, $second]]]));
            self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => ['$in' => [$first, $second]]]));
            self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => ['$in' => [$first, $second]]]));
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('registration_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public static function metadataChanges(): iterable
    {
        yield 'notice' => ['notice'];
        yield 'academic' => ['academic'];
    }

    #[DataProvider('metadataChanges')]
    public function test_authority_change_between_validation_and_consumption_aborts_provisioning(string $kind): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $service = new SyntheticRegistrationService(app(SyntheticRegistrationCrypto::class), app(SystemIdIssuer::class), function () use ($kind): void {
            if ($kind === 'notice') {
                $this->authority->selectCollection('notices')->updateOne(['_id' => $this->id.':terms'], ['$set' => ['content_hash' => str_repeat('b', 64)]]);
            } else {
                $this->authority->selectCollection('academic_catalogue')->updateOne(['_id' => $this->id], ['$set' => ['yearLevels' => []]]);
            }
        });
        $this->app->instance(SyntheticRegistrationService::class, $service);
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertStatus(409);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
    }

    #[DataProvider('localNoticeChanges')]
    public function test_local_notice_change_after_resolution_cannot_provision_a_student(string $kind): void
    {
        [$id] = $this->begin();
        $code = $this->code($id);
        $service = new SyntheticRegistrationService(app(SyntheticRegistrationCrypto::class), app(SystemIdIssuer::class), function () use ($kind): void {
            $pin = $this->authority->selectCollection('notices')->findOne(['_id' => $this->id.':terms']);
            $change = match ($kind) {
                'retired' => ['status' => 'retired'],
                'content' => ['content_hash' => new Binary(hash('sha256', 'different-test-content', true))],
                'future' => ['effective_at' => new UTCDateTime((time() + 300) * 1000)],
            };
            $this->db->selectCollection('official_notice_versions')->updateOne(['_id' => $pin['version_id']], ['$set' => $change]);
        });
        $status = 200;
        try {
            $service->verify($id, $code);
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        }
        self::assertSame(409, $status);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
    }

    public static function localNoticeChanges(): array
    {
        return [['retired'], ['content'], ['future']];
    }

    public function test_issuer_outage_leaves_the_challenge_unconsumed_and_no_account(): void
    {
        [$id,$token] = $this->begin();
        $code = $this->code($id);
        $this->app->instance(SystemIdIssuer::class, new class implements SystemIdIssuer
        {
            public function reserve(string $operationId, string $intentFingerprint): SystemIdAllocation
            {
                throw new SecurityStateUnavailable('synthetic-issuer-outage');
            }

            public function lookup(string $operationId): ?SystemIdAllocation
            {
                return null;
            }
        });
        $this->postJson('/api/v1/auth/email-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $token])->assertStatus(503);
        self::assertNull($this->db->selectCollection('users')->findOne(['_id' => $id]));
        self::assertFalse(isset($this->db->selectCollection('auth_challenges')->findOne(['_id' => $id])['consumed_at']));
        self::assertNull($this->authority->selectCollection('system_ids_v1')->findOne(['_id' => $id]));
    }

    #[DataProvider('publicationMetadata')]
    public function test_registration_rejects_locally_substituted_publication_metadata(string $field): void
    {
        $pin = $this->authority->selectCollection('notices')->findOne(['_id' => $this->id.':terms']);
        $value = match ($field) {
            'version_label' => 'substituted-'.substr($this->id, 0, 20),'effective_at' => new UTCDateTime((time() - 120) * 1000),default => (string) Str::uuid()
        };
        $this->db->selectCollection('official_notice_versions')->updateOne(['_id' => $pin['version_id']], ['$set' => [$field => $value]]);
        $input = $this->input;
        if ($field === 'version_label') {
            $input['termsVersion'] = $value;
        }
        try {
            $r = $this->postJson('/api/v1/auth/registrations', $input + ['_token' => $this->csrf()]);
            if ($r->status() === 200) {
                $this->registrations[] = $r->json('challengeId');
            }
            $r->assertStatus(409);
        } finally {
            if ($field === 'version_label') {
                $this->db->selectCollection('official_notice_versions')->deleteOne(['_id' => $pin['version_id']]);
            }
        }
    }

    public static function publicationMetadata(): array
    {
        return [['approval_id'], ['stored_object_id'], ['version_label'], ['effective_at']];
    }
}
