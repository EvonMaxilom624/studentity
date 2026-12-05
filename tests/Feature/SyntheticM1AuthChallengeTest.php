<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Security\AccessDecision;
use App\Domain\Security\AuthorizationContext;
use App\Domain\Security\ResourceScope;
use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\AccessDecisionAuditRecorder;
use App\Infrastructure\SyntheticM1\SyntheticAuthChallengeService;
use App\Infrastructure\SyntheticM1\SyntheticAuthCrypto;
use App\Infrastructure\SyntheticM1\SyntheticAuthenticationAudit;
use App\Infrastructure\SyntheticM1\SyntheticCredentialProvider;
use App\Models\AuthenticatedUser;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class SyntheticM1AuthChallengeTest extends SyntheticM1TestCase
{
    private array $challenges = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
    }

    private function authority()
    {
        return new Database($this->db->getManager(), 'studentity_synthetic_m1_authority');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                foreach ($this->db->selectCollection('auth_challenges')->find(['runtime_namespace' => $this->id]) as $row) {
                    $this->challenges[] = $row['_id'];
                }
                foreach (array_unique($this->challenges) as $id) {
                    $this->db->selectCollection('auth_challenges')->deleteOne(['_id' => $id]);
                    $this->authority()->selectCollection('authentication_challenges_v1')->deleteOne(['_id' => $id]);
                    $this->authority()->selectCollection('authentication_mailbox_v1')->deleteOne(['_id' => $id]);
                }
                $this->db->selectCollection('login_limits')->deleteMany(['_id' => ['$regex' => '^iam03:'.preg_quote($this->id, '/').':']]);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function csrf(): string
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $cookie = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function begin(string $purpose = 'login', ?string $email = null): array
    {
        $token = $this->csrf();
        $path = $purpose === 'login' ? '/api/v1/auth/sessions/otp-challenges' : '/api/v1/auth/password-reset-requests';
        $response = $this->postJson($path, ['email' => $email ?? $this->id.'@example.invalid', '_token' => $token])->assertStatus(202);
        $row = $this->db->selectCollection('auth_challenges')->findOne(['runtime_namespace' => $this->id, 'purpose' => 'synthetic.auth.'.$purpose.'.v1'], ['sort' => ['created_at' => -1]]);
        $id = $row['_id'];
        $this->challenges[] = $id;
        $mail = $this->authority()->selectCollection('authentication_mailbox_v1')->findOne(['_id' => $id]);
        $cipher = app(SyntheticAuthCrypto::class)->cipher();
        $data = json_decode($cipher->open($mail['ciphertext'], $cipher->keyId, 'synthetic.auth.mail.v1:'.$id), true);

        return [$id, $data['secret'], $token, $response];
    }

    private function verify(string $id, #[\SensitiveParameter] string $code, #[\SensitiveParameter] string $csrf)
    {
        return $this->postJson('/api/v1/auth/sessions/otp-verifications', ['challengeId' => $id, 'oneTimeCode' => $code, '_token' => $csrf]);
    }

    private function reset(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $csrf, #[\SensitiveParameter] string $password = 'new-synthetic-password-only')
    {
        return $this->postJson('/api/v1/auth/password-reset-completions', ['token' => $secret, 'newPassword' => $password, '_token' => $csrf]);
    }

    public static function invalidProofStates(): iterable
    {
        foreach (['login', 'reset'] as $kind) {
            foreach (['expired', 'purpose', 'cipher', 'retired', 'unverified', 'disabled', 'epoch', 'grant'] as $change) {
                yield $kind.'-'.$change => [$kind, $change];
            }
        }
    }

    #[DataProvider('invalidProofStates')]
    public function test_invalid_or_stale_proofs_never_create_a_session_or_change_password(string $kind, string $change): void
    {
        [$id, $secret, $csrf] = $this->begin($kind);
        $originalHash = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id])['secret_hash'];
        if ($change === 'expired') {
            $this->authority()->selectCollection('authentication_challenges_v1')->updateOne(['_id' => $id], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        } elseif ($change === 'purpose') {
            $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['purpose' => 'synthetic.registration.email.v1']]);
        } elseif ($change === 'cipher') {
            $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
            $bytes = $row['protected_payload']->getData();
            $bytes[30] = chr(ord($bytes[30]) ^ 1);
            $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['protected_payload' => new Binary($bytes)]]);
        } elseif ($change === 'retired') {
            $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$set' => ['retired_at' => new UTCDateTime]]);
        } elseif ($change === 'unverified') {
            $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$unset' => ['verified_at' => '']]);
        } elseif ($change === 'disabled') {
            $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
        } elseif ($change === 'epoch') {
            $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$inc' => ['security_epoch' => 1]]);
        } else {
            $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => false]]);
        }
        ($kind === 'login' ? $this->verify($id, $secret, $csrf) : $this->reset($secret, $csrf))->assertUnauthorized();
        self::assertSame($originalHash, $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id])['secret_hash']);
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        self::assertSame('pending', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
    }

    public function test_wrong_code_budget_cannot_be_reset_by_restoring_local_attempt_count(): void
    {
        [$id, $code] = $this->begin();
        $wrong = $code === '111111' ? '222222' : '111111';
        $service = app(SyntheticAuthChallengeService::class);
        for ($i = 0; $i < 5; $i++) {
            try {
                $service->login($id, $wrong, fn () => str_repeat('a', 64));
                self::fail('Wrong code accepted');
            } catch (HttpExceptionInterface $error) {
                self::assertSame(401, $error->getStatusCode());
            }
            $this->db->selectCollection('auth_challenges')->updateOne(['_id' => $id], ['$set' => ['attempts' => 0]]);
        }
        self::assertSame(5, $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['attempts']);
        $this->verify($id, $code, $this->csrf())->assertUnauthorized();
    }

    public function test_reset_replay_and_old_backup_cannot_revive_sessions_credentials_or_proofs(): void
    {
        [$cookie] = $this->signIn();
        $oldUser = $this->db->selectCollection('users')->findOne(['_id' => $this->id]);
        $oldSession = $this->db->selectCollection('user_sessions')->findOne(['user_id' => $this->id]);
        $oldCredential = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id]);
        $this->defaultCookies = [];
        [$id, $secret, $csrf] = $this->begin('reset');
        $oldProof = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $this->reset($secret, $csrf)->assertOk();
        $oldUser['security_epoch'] = new Int64((int) (string) $oldUser['security_epoch']);
        $oldSession['security_epoch'] = new Int64((int) (string) $oldSession['security_epoch']);
        $this->db->selectCollection('users')->replaceOne(['_id' => $this->id], $oldUser);
        $this->db->selectCollection('user_sessions')->replaceOne(['_id' => $oldSession['_id']], $oldSession);
        $this->db->selectCollection('credentials')->replaceOne(['_id' => $oldCredential['_id']], $oldCredential);
        $this->db->selectCollection('auth_challenges')->replaceOne(['_id' => $id], $oldProof);
        $this->withCookie('studentity_synthetic_m1', $cookie)->getJson('/api/v1/me')->assertUnauthorized();
        $this->defaultCookies = [];
        $token = $this->csrf();
        $this->reset($secret, $token)->assertUnauthorized();
        // Restore test fixture to one active password to isolate checkpoint denial from duplicate-credential denial.
        $this->db->selectCollection('credentials')->updateMany(['user_id' => $this->id, '_id' => ['$ne' => $oldCredential['_id']]], ['$set' => ['invalidated_at' => new UTCDateTime]]);
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertUnauthorized();
    }

    public function test_staff_otp_remains_mfa_pending_and_ordinary_reset_is_inert(): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'coordinator'], '$unset' => ['system_id' => '']]);
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['role_name' => 'coordinator', 'program_id' => (string) Str::uuid()]]);
        $this->authorizeFixtureState();
        [$id, $code, $csrf] = $this->begin();
        $this->cookie($this->verify($id, $code, $csrf)->assertOk()->assertJson(['authenticated' => false, 'mfaPending' => true]));
        $this->getJson('/api/v1/me')->assertForbidden();
        $this->defaultCookies = [];
        [, $secret, $csrf] = $this->begin('reset');
        $this->reset($secret, $csrf)->assertUnauthorized();
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
    }

    public function test_csrf_closed_inputs_real_email_refusal_and_recipient_cooldown(): void
    {
        foreach (['sessions/otp-challenges', 'sessions/otp-verifications', 'password-reset-requests', 'password-reset-completions'] as $path) {
            $this->postJson('/api/v1/auth/'.$path, [])->assertStatus(419);
        }
        $csrf = $this->csrf();
        $this->postJson('/api/v1/auth/sessions/otp-challenges', ['email' => 'synthetic@example.com', '_token' => $csrf])->assertStatus(422);
        $this->postJson('/api/v1/auth/sessions/otp-challenges', ['email' => $this->id.'@example.invalid', 'role' => 'system_administrator', '_token' => $csrf])->assertStatus(422);
        $this->begin();
        $this->postJson('/api/v1/auth/sessions/otp-challenges', ['email' => $this->id.'@example.invalid', '_token' => $csrf])->assertStatus(429)->assertHeader('Retry-After', '30');
        $this->postJson('/api/v1/auth/password-reset-completions', ['token' => 'malformed', 'newPassword' => 'short', '_token' => $csrf])->assertStatus(422);
        $this->postJson('/api/v1/auth/password-reset-completions', ['token' => 'malformed', 'newPassword' => "synthetic\0password", '_token' => $csrf])->assertStatus(422);
    }

    public function test_dedicated_key_is_required_without_global_key_fallback(): void
    {
        [$id, $code, $csrf] = $this->begin();
        config(['synthetic_m1.authentication_key' => null]);
        $this->verify($id, $code, $csrf)->assertStatus(503);
        $this->postJson('/api/v1/auth/password-reset-requests', ['email' => $this->id.'@example.invalid', '_token' => $csrf])->assertStatus(503);
    }

    private function race(array $operations, string $phase = 'after'): array
    {
        $barrier = (string) Str::uuid();
        $workers = [];
        try {
            foreach ($operations as $operation) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/synthetic-auth-worker.php')], base_path(), ['APP_ENV' => 'testing', 'STUDENTITY_SYNTHETIC_M1' => 'true']);
                $worker->setInput(json_encode($operation + ['barrier' => $barrier, 'phase' => $phase, 'workers' => count($operations), 'key' => config('synthetic_m1.authentication_key'), 'namespace' => $this->id], JSON_THROW_ON_ERROR));
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }
            $statuses = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertSame(0, $worker->getExitCode());
                $statuses[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR)['status'];
            }
            self::assertSame(count($operations), $this->db->selectCollection('auth_test_barriers')->findOne(['_id' => $barrier])['ready']);

            return $statuses;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(0);
                }
            }
            $this->db->selectCollection('auth_test_barriers')->deleteOne(['_id' => $barrier]);
        }
    }

    public static function proofKinds(): array
    {
        return [['login'], ['reset']];
    }

    #[DataProvider('proofKinds')]
    public function test_two_processes_consume_one_proof_exactly_once(string $kind): void
    {
        [$id, $secret] = $this->begin($kind);
        $operation = ['kind' => $kind, 'challengeId' => $id, 'secret' => $secret];
        $statuses = $this->race([$operation, $operation]);
        sort($statuses);
        self::assertSame([200, 401], $statuses);
        self::assertSame('consumed', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
        self::assertSame($kind === 'login' ? 1 : 2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame($kind === 'login' ? 1 : 0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'invalidated_at' => ['$exists' => false]]));
    }

    private function expireOwnedCooldowns(): void
    {
        $this->db->selectCollection('login_limits')->updateMany(['_id' => ['$regex' => '^iam03:'.preg_quote($this->id, '/').':']], ['$set' => ['expires' => new UTCDateTime(0)]]);
    }

    public function test_two_different_reset_tokens_cannot_both_change_password(): void
    {
        [$one, $secretOne] = $this->begin('reset');
        $this->expireOwnedCooldowns();
        [$two, $secretTwo] = $this->begin('reset');
        $statuses = $this->race([['kind' => 'reset', 'challengeId' => $one, 'secret' => $secretOne], ['kind' => 'reset', 'challengeId' => $two, 'secret' => $secretTwo]]);
        sort($statuses);
        self::assertSame([200, 401], $statuses);
        self::assertSame(2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_parallel_wrong_guesses_share_five_attempt_budget(): void
    {
        [$id, $code, $csrf] = $this->begin();
        $wrong = $code === '111111' ? '222222' : '111111';
        $operation = ['kind' => 'login', 'challengeId' => $id, 'secret' => $wrong];
        self::assertSame(array_fill(0, 6, 401), $this->race(array_fill(0, 6, $operation), 'before'));
        self::assertSame(5, $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['attempts']);
        $this->verify($id, $code, $csrf)->assertUnauthorized();
    }

    public function test_otp_login_racing_reset_never_leaves_old_epoch_session_active(): void
    {
        [$login, $code] = $this->begin();
        [$reset, $secret] = $this->begin('reset');
        [$loginStatus, $resetStatus] = $this->race([['kind' => 'login', 'challengeId' => $login, 'secret' => $code], ['kind' => 'reset', 'challengeId' => $reset, 'secret' => $secret]]);
        self::assertContains($loginStatus, [200, 401]);
        self::assertContains($resetStatus, [200, 401]);
        self::assertContains(200, [$loginStatus, $resetStatus]);
        $user = $this->db->selectCollection('users')->findOne(['_id' => $this->id]);
        if ((int) (string) $user['security_epoch'] === 2) {
            self::assertSame(200, $resetStatus);
            self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id, 'revoked_at' => ['$exists' => false]]));
            self::assertSame(0, $this->authority()->selectCollection('sessions')->countDocuments(['user' => $this->id, 'revoked' => false]));
        } else {
            self::assertSame([200, 401], [$loginStatus, $resetStatus]);
        }
    }

    public function test_reset_invalidates_all_outstanding_login_and_reset_proofs(): void
    {
        [$login, $code] = $this->begin();
        [$first, $secretOne] = $this->begin('reset');
        $this->expireOwnedCooldowns();
        [, $secretTwo, $csrf] = $this->begin('reset');
        $this->reset($secretTwo, $csrf)->assertOk();
        $this->defaultCookies = [];
        $csrf = $this->csrf();
        $this->verify($login, $code, $csrf)->assertUnauthorized();
        $this->reset($secretOne, $csrf)->assertUnauthorized();
        self::assertSame('consumed', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $first])['state']);
    }

    public function test_consumed_otp_cannot_be_revived_by_restored_application_proof(): void
    {
        [$id, $code, $csrf] = $this->begin();
        $old = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        $this->cookie($this->verify($id, $code, $csrf)->assertOk());
        $this->db->selectCollection('auth_challenges')->replaceOne(['_id' => $id], $old);
        $this->defaultCookies = [];
        $this->verify($id, $code, $this->csrf())->assertUnauthorized();
        self::assertSame(1, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_otp_audit_failure_rolls_back_consumption_both_sessions_and_checkpoint(): void
    {
        [$id, $code, $csrf] = $this->begin();
        $this->app->instance(SyntheticAuthenticationAudit::class, new class extends SyntheticAuthenticationAudit
        {
            public function record(Database $database, bool $allowed, ?string $actor, ?Session $session = null): void
            {
                if ($allowed) {
                    throw new \RuntimeException('synthetic-private-audit-failure');
                }
                parent::record($database, $allowed, $actor, $session);
            }
        });
        $this->verify($id, $code, $csrf)->assertStatus(500)->assertDontSee('synthetic-private-audit-failure');
        self::assertSame('pending', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        self::assertSame(0, $this->authority()->selectCollection('sessions')->countDocuments(['user' => $this->id]));
        $this->app->instance(SyntheticAuthenticationAudit::class, new SyntheticAuthenticationAudit);
        $this->defaultCookies = [];
        $this->cookie($this->verify($id, $code, $this->csrf())->assertOk());
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_reset_dependency_failure_rolls_back_password_epoch_sessions_and_proofs(): void
    {
        [$cookie] = $this->signIn();
        $this->defaultCookies = [];
        [$id, $secret, $csrf] = $this->begin('reset');
        $this->app->instance(AccessDecisionAuditRecorder::class, new class(app('db')->connection('mongodb')->getDatabase()) extends AccessDecisionAuditRecorder
        {
            public function record(?AuthorizationContext $context, ResourceScope $scope, string $ability, AccessDecision $decision, string $correlationId, ?Session $session = null): void
            {
                if ($ability === 'authentication.password_reset') {
                    throw new SecurityStateUnavailable('synthetic-private-dependency-failure');
                }
                parent::record($context, $scope, $ability, $decision, $correlationId, $session);
            }
        });
        $hash = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id])['secret_hash'];
        $response = $this->reset($secret, $csrf)->assertStatus(503)->assertDontSee('synthetic-private-dependency-failure');
        self::assertSame('pending', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id]));
        self::assertSame($hash, $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id])['secret_hash']);
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame(1, (int) $this->authority()->selectCollection('accounts')->findOne(['_id' => $this->id])['epoch']);
        $this->withCookie('studentity_synthetic_m1', $cookie)->getJson('/api/v1/me')->assertOk();
        $this->app->instance(AccessDecisionAuditRecorder::class, new AccessDecisionAuditRecorder(app('db')->connection('mongodb')->getDatabase()));
        $this->defaultCookies = [];
        $this->reset($secret, $this->csrf())->assertOk();
    }

    #[DataProvider('proofKinds')]
    public function test_email_retirement_between_validation_and_consume_aborts_all_changes(string $kind): void
    {
        [$id, $secret, $csrf] = $this->begin($kind);
        $this->app->instance(SyntheticAuthChallengeService::class, new SyntheticAuthChallengeService(app(SyntheticAuthCrypto::class), function (): void {
            $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$set' => ['retired_at' => new UTCDateTime]]);
        }));
        ($kind === 'login' ? $this->verify($id, $secret, $csrf) : $this->reset($secret, $csrf))->assertUnauthorized();
        self::assertSame('pending', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id]));
    }

    public function test_missing_current_authority_denies_even_valid_reset_proof(): void
    {
        [$id, $secret, $csrf] = $this->begin('reset');
        $this->authority()->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
        $this->reset($secret, $csrf)->assertStatus(503);
        self::assertSame('pending', $this->authority()->selectCollection('authentication_challenges_v1')->findOne(['_id' => $id])['state']);
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
    }

    public function test_reset_of_passwordless_student_creates_only_one_current_password(): void
    {
        $this->db->selectCollection('credentials')->updateMany(['user_id' => $this->id], ['$set' => ['invalidated_at' => new UTCDateTime]]);
        $this->authorizeFixtureState();
        [, $secret, $csrf] = $this->begin('reset');
        $this->reset($secret, $csrf)->assertOk();
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $this->id, 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_cross_purpose_proofs_and_foreign_account_fields_are_rejected(): void
    {
        [$login, $code, $csrf] = $this->begin();
        [$reset, $secret] = $this->begin('reset');
        $this->verify($reset, $code, $csrf)->assertUnauthorized();
        $this->reset($login.'.'.str_repeat('a', 64), $csrf)->assertUnauthorized();
        $this->postJson('/api/v1/auth/password-reset-completions', ['token' => $secret, 'newPassword' => 'new-synthetic-password-only', 'userId' => (string) Str::uuid(), '_token' => $csrf])->assertStatus(422);
        self::assertSame(1, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
    }

    public function test_public_failure_and_audit_logs_never_include_password_code_token_or_keys(): void
    {
        [, $secret, $csrf] = $this->begin('reset');
        [$id, $code] = $this->begin();
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context], JSON_THROW_ON_ERROR);
        });
        $bad = substr($secret, 0, -1).(substr($secret, -1) === 'a' ? 'b' : 'a');
        $response = $this->reset($bad, $csrf);
        $response->assertUnauthorized();
        $messages[] = $response->getContent();
        $this->verify($id, $code === '111111' ? '222222' : '111111', $csrf)->assertUnauthorized();
        foreach ($this->db->selectCollection('audit_events')->find(['target_id' => ['$in' => $this->challenges]]) as $event) {
            $messages[] = json_encode($event, JSON_THROW_ON_ERROR);
        }
        self::assertNotEmpty($messages);
        foreach ($messages as $message) {
            foreach ([$secret, $code, 'new-synthetic-password-only', config('synthetic_m1.authentication_key')] as $value) {
                self::assertStringNotContainsString($value, $message);
            }
        }
    }

    public function test_unknown_unverified_and_disabled_reset_starts_are_neutral_and_inert(): void
    {
        $bodies = [];
        foreach (['missing', 'unverified', 'disabled'] as $state) {
            $this->expireOwnedCooldowns();
            if ($state === 'unverified') {
                $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$unset' => ['verified_at' => '']]);
            } elseif ($state === 'disabled') {
                $this->db->selectCollection('user_emails')->updateOne(['user_id' => $this->id], ['$set' => ['verified_at' => new UTCDateTime]]);
                $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
            }
            [, $secret, $csrf, $response] = $this->begin('reset', $state === 'missing' ? 'absent-'.$this->id.'@example.invalid' : null);
            $bodies[] = $response->json();
            $this->reset($secret, $csrf)->assertUnauthorized();
        }
        self::assertSame([['accepted' => true], ['accepted' => true], ['accepted' => true]], $bodies);
    }

    public function test_restoring_credentials_alone_cannot_revive_reset_password(): void
    {
        $oldCredential = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id]);
        [, $secret, $csrf] = $this->begin('reset');
        $this->reset($secret, $csrf)->assertOk();
        $this->db->selectCollection('credentials')->updateMany(['user_id' => $this->id], ['$set' => ['invalidated_at' => new UTCDateTime]]);
        $this->db->selectCollection('credentials')->replaceOne(['_id' => $oldCredential['_id']], $oldCredential);
        $this->defaultCookies = [];
        $csrf = $this->csrf();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $csrf])->assertUnauthorized();
        self::assertSame(2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
        self::assertSame(2, (int) $this->authority()->selectCollection('accounts')->findOne(['_id' => $this->id])['epoch']);
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_new_challenge_start_cannot_recreate_missing_account_authority(): void
    {
        $this->signIn();
        $this->defaultCookies = [];
        $this->authority()->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
        [$id, $code, $csrf] = $this->begin();
        self::assertNull($this->authority()->selectCollection('accounts')->findOne(['_id' => $this->id]));
        $this->verify($id, $code, $csrf)->assertUnauthorized();
    }

    public function test_password_login_cannot_recreate_missing_account_authority(): void
    {
        $this->signIn();
        $this->defaultCookies = [];
        $this->authority()->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertUnauthorized();
        self::assertNull($this->authority()->selectCollection('accounts')->findOne(['_id' => $this->id]));
    }

    public function test_password_authority_is_bound_to_the_credential_actually_verified(): void
    {
        $old = $this->db->selectCollection('credentials')->findOne(['user_id' => $this->id]);
        $currentHash = app('hash')->make('current-synthetic-password-only');
        $this->db->selectCollection('credentials')->updateOne(['_id' => $old['_id']], ['$set' => ['secret_hash' => $currentHash]]);
        $this->authorizeFixtureState();
        $this->db->selectCollection('credentials')->replaceOne(['_id' => $old['_id']], $old);
        $restoreCurrent = function () use ($old, $currentHash): void {
            $this->db->selectCollection('credentials')->updateOne(['_id' => $old['_id']], ['$set' => ['secret_hash' => $currentHash]]);
        };
        $hasher = new class($restoreCurrent) extends BcryptHasher
        {
            public function __construct(private \Closure $restore)
            {
                parent::__construct(['rounds' => 4]);
            }

            public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = [])
            {
                $result = parent::check($value, $hashedValue, $options);
                ($this->restore)();

                return $result;
            }
        };
        Auth::provider('synthetic-m1', fn () => new SyntheticCredentialProvider($hasher, AuthenticatedUser::class));
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $this->csrf()])->assertUnauthorized();
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_otp_login_consumes_once_rotates_cookie_and_csrf_and_allows_only_self(): void
    {
        [$id, $code, $csrf] = $this->begin();
        $old = end($this->cookies);
        $response = $this->verify($id, $code, $csrf)->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]);
        $new = $this->cookie($response);
        self::assertNotSame($old, $new);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
        $this->verify($id, $code, $csrf)->assertStatus(419);
        $this->defaultCookies = [];
        $this->verify($id, $code, $this->csrf())->assertUnauthorized();
        self::assertSame(1, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_password_reset_changes_only_own_password_and_revokes_old_session(): void
    {
        [$cookie] = $this->signIn();
        $this->defaultCookies = [];
        [$id, $secret, $csrf] = $this->begin('reset');
        $this->reset($secret, $csrf)->assertOk()->assertJson(['accepted' => true]);
        self::assertSame(1, $this->db->selectCollection('audit_events')->countDocuments(['actor_user_id' => $this->id, 'event_redacted.ability' => 'authentication.password_reset', 'event_redacted.allowed' => true]));
        $this->withCookie('studentity_synthetic_m1', $cookie)->getJson('/api/v1/me')->assertUnauthorized();
        $this->defaultCookies = [];
        $token = $this->csrf();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertUnauthorized();
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'new-synthetic-password-only', '_token' => $token])->assertOk();
        $this->cookie($response);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id);
        self::assertSame(2, (int) (string) $this->db->selectCollection('users')->findOne(['_id' => $this->id])['security_epoch']);
    }

    public function test_known_and_missing_starts_have_same_public_shape_and_no_secrets(): void
    {
        [$id, $code, , $known] = $this->begin();
        [$other, $unused, $csrf, $missing] = $this->begin('login', 'absent-'.$this->id.'@example.invalid');
        self::assertSame(array_keys($known->json()), array_keys($missing->json()));
        self::assertSame($known->json('message'), $missing->json('message'));
        foreach ([$known, $missing] as $response) {
            foreach ([$code, $unused, config('synthetic_m1.authentication_key')] as $secret) {
                self::assertStringNotContainsString($secret, $response->getContent());
            }
        }
        $this->verify($other, $unused, $csrf)->assertUnauthorized();
        $challenge = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $id]);
        self::assertStringNotContainsString($code, json_encode($challenge));
        self::assertStringNotContainsString($this->id.'@example.invalid', json_encode($challenge));
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }
}
