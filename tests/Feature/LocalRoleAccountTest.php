<?php

namespace Tests\Feature;

use App\Domain\Authentication\Totp;
use App\Infrastructure\SyntheticM1\LocalRoleAccounts;
use App\Infrastructure\SyntheticM1\LocalRoleAccountService;
use App\Infrastructure\SyntheticM1\SyntheticAccountState;
use App\Infrastructure\SyntheticM1\SyntheticMfaCrypto;
use Illuminate\Support\Facades\Hash;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\SyntheticM1TestCase;

final class LocalRoleAccountTest extends SyntheticM1TestCase
{
    private array $owned = [];

    private const TEMP = 'fixture-temporary-password-only';

    private const NEW = 'fixture-permanent-password-only';

    protected function setUp(): void
    {
        parent::setUp();
        config(['synthetic_m1.local_accounts' => true, 'synthetic_m1.local_account_namespace' => $this->id,
            'synthetic_m1.mfa_key' => 'base64:'.base64_encode(random_bytes(32))]);
        LocalRoleAccounts::schema($this->db, true);
    }

    private function authority(): Database
    {
        return LocalRoleAccounts::authority($this->db);
    }

    private function account(string $role = 'student'): array
    {
        $account = app(LocalRoleAccountService::class)->provision($role, self::TEMP);
        $this->owned[] = $account['id'];

        return $account;
    }

    private function csrf(): string
    {
        $cookie = $this->cookie($this->get('/sanctum/csrf-cookie')->assertNoContent());
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $cookie)]);

        return json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
    }

    private function setupBody(array $account): array
    {
        return ['alias' => $account['alias'], 'temporaryPassword' => self::TEMP, 'password' => self::NEW, 'password_confirmation' => self::NEW, '_token' => $this->csrf()];
    }

    private function assertRejected(int $expected, callable $action): void
    {
        try {
            $action();
            self::fail('Expected rejection.');
        } catch (HttpExceptionInterface $error) {
            self::assertSame($expected, $error->getStatusCode());
        }
    }

    public function test_three_roles_are_pending_with_scoped_grants_without_claiming_verified_email_or_student_identity(): void
    {
        if ($this->db->selectCollection('role_grants')->countDocuments(['role_name' => 'system_admin', 'is_active' => true])) {
            $this->markTestSkipped('An existing active administrator must never be deactivated by this fixture.');
        }
        $programs = [];
        foreach (array_keys(LocalRoleAccounts::ROLES) as $role) {
            $account = $this->account($role);
            $user = $this->db->selectCollection('users')->findOne(['_id' => $account['id']]);
            self::assertSame($role, $user['kind']);
            self::assertTrue($user['local_test_account']);
            self::assertFalse(isset($user['system_id']));
            self::assertSame(0, $this->db->selectCollection('user_emails')->countDocuments(['user_id' => $account['id']]));
            self::assertFalse(LocalRoleAccounts::ready($this->db, $account['id']));
            $grant = $this->db->selectCollection('role_grants')->findOne(['user_id' => $account['id']]);
            self::assertTrue($grant['permission_set']['account.read']);
            if ($role === 'system_admin') {
                self::assertFalse(isset($grant['program_id']));
            } else {
                $programs[] = $grant['program_id'];
            }
            $this->assertRejected(409, fn () => app(LocalRoleAccountService::class)->provision($role, self::NEW));
        }
        self::assertSame($programs[0], $programs[1]);
    }

    public function test_pending_password_cannot_login_and_setup_rotates_credential_without_auto_login(): void
    {
        $account = $this->account();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $account['alias'], 'password' => self::TEMP, '_token' => $this->csrf()])->assertUnauthorized();
        $this->postJson('/api/v1/local-test/first-password', $this->setupBody($account))->assertOk()->assertJson(['passwordSetupRequired' => false, 'signInRequired' => true, 'mfaRequired' => false]);
        self::assertTrue(LocalRoleAccounts::ready($this->db, $account['id']));
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $account['id']]));
        self::assertSame(2, (int) $this->db->selectCollection('users')->findOne(['_id' => $account['id']])['security_epoch']);
        self::assertSame(2, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id']]));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id'], 'invalidated_at' => ['$exists' => false]]));
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $account['alias'], 'password' => self::TEMP, '_token' => $this->csrf()])->assertUnauthorized();
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $account['alias'], 'password' => self::NEW, '_token' => $this->csrf()])->assertOk()->assertJson(['authenticated' => true, 'mfaPending' => false]);
        $this->cookie($response);
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_setup_rejects_csrf_extra_fields_wrong_temporary_and_reuse(): void
    {
        $account = $this->account();
        $body = $this->setupBody($account);
        $this->postJson('/api/v1/local-test/first-password', array_diff_key($body, ['_token' => true]))->assertStatus(419);
        $this->postJson('/api/v1/local-test/first-password', $body + ['role' => 'system_admin'])->assertUnprocessable();
        $this->postJson('/api/v1/local-test/first-password', array_replace($body, ['temporaryPassword' => 'wrong-fixture-password-only']))->assertUnauthorized();
        $this->postJson('/api/v1/local-test/first-password', array_replace($body, ['password' => self::TEMP, 'password_confirmation' => self::TEMP]))->assertUnprocessable();
        $this->postJson('/api/v1/local-test/first-password', $body)->assertOk();
        $this->assertRejected(401, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        $this->assertRejected(409, fn () => app(LocalRoleAccountService::class)->prepare('student', self::TEMP));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id'], 'invalidated_at' => ['$exists' => false]]));
    }

    public function test_expired_setup_and_missing_authority_fail_closed_without_rotating_password(): void
    {
        $account = $this->account();
        $this->authority()->selectCollection('local_test_accounts_v1')->updateOne(['_id' => $account['id']], ['$set' => ['expires_at' => new UTCDateTime(0)]]);
        $this->assertRejected(409, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        $this->authority()->selectCollection('accounts')->deleteOne(['_id' => $account['id']]);
        $this->assertRejected(503, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id']]));
    }

    public function test_revoked_grants_cannot_be_reactivated_by_password_preparation(): void
    {
        $account = $this->account();
        $this->db->selectCollection('role_grants')->updateMany(['user_id' => $account['id']], ['$set' => ['is_active' => false]]);
        // Explicit fixture authority records a legitimate revocation, not a stale-pin mismatch.
        $state = new SyntheticAccountState(app('db')->connection('mongodb')->getDatabase());
        $session = app('db')->connection('mongodb')->getDatabase()->getManager()->startSession();
        try {
            $context = $state->context($account['id'], $session);
        } finally {
            $session->endSession();
        }
        $this->authority()->selectCollection('accounts')->updateOne(['_id' => $account['id']], ['$set' => ['authorization' => $context->authorizationDigest()]]);
        $this->assertRejected(403, fn () => app(LocalRoleAccountService::class)->prepare('student', self::NEW));
        self::assertSame(0, $this->db->selectCollection('role_grants')->countDocuments(['user_id' => $account['id'], 'is_active' => true]));
    }

    public function test_console_only_reissue_invalidates_old_temporary_and_cannot_reset_completed_account(): void
    {
        $account = $this->account();
        app(LocalRoleAccountService::class)->prepare('student', 'replacement-fixture-temporary-only');
        $this->assertRejected(401, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        app(LocalRoleAccountService::class)->finish($account['alias'], 'replacement-fixture-temporary-only', self::NEW);
        $this->assertRejected(409, fn () => app(LocalRoleAccountService::class)->prepare('student', self::TEMP));
        $current = $this->db->selectCollection('credentials')->findOne(['user_id' => $account['id'], 'invalidated_at' => ['$exists' => false]]);
        self::assertTrue(Hash::check(self::NEW, $current['secret_hash']));
    }

    public function test_local_routes_are_unavailable_when_disabled_hosted_or_nonloopback(): void
    {
        $this->getJson('/api/v1/local-test/config')->assertOk()->assertJsonPath('scope', 'local-test-only');
        config(['synthetic_m1.local_accounts' => false]);
        $this->getJson('/api/v1/local-test/config')->assertNotFound();
        config(['synthetic_m1.local_accounts' => true, 'synthetic_m1.hosted' => true]);
        self::assertFalse(LocalRoleAccounts::enabled());
        config(['synthetic_m1.hosted' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])->getJson('/api/v1/local-test/config')->assertNotFound();
    }

    public static function staffRoles(): array
    {
        return [['coordinator'], ['system_admin']];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_must_enroll_totp_and_keep_role_authorization(string $role): void
    {
        if ($role === 'system_admin' && $this->db->selectCollection('role_grants')->countDocuments(['role_name' => 'system_admin', 'is_active' => true])) {
            $this->markTestSkipped('Existing active admin preserved.');
        }
        $account = $this->account($role);
        app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW);
        $this->cookie($this->postJson('/api/v1/auth/sessions/password', ['identifier' => $account['alias'], 'password' => self::NEW, '_token' => $this->csrf()])->assertOk()->assertJson(['authenticated' => false, 'mfaPending' => true]));
        $this->getJson('/api/v1/me')->assertForbidden();
        $csrf = $this->csrf();
        $response = $this->postJson('/api/v1/me/mfa-enrollments', ['password' => self::NEW, '_token' => $csrf])->assertOk();
        $enrollment = $response->json('challengeId');
        $row = $this->db->selectCollection('auth_challenges')->findOne(['_id' => $enrollment]);
        $cipher = app(SyntheticMfaCrypto::class)->cipher();
        $seed = $cipher->open($row['encrypted_secret'], $cipher->keyId, 'synthetic.mfa.enrollment.v1:'.$enrollment.':'.$account['id'].':'.hash('sha256', end($this->cookies)));
        $hello = iterator_to_array($this->db->command(['hello' => 1]), false)[0];
        $this->cookie($this->postJson('/api/v1/me/mfa-enrollments/'.$enrollment.'/confirm', ['oneTimeCode' => Totp::code($seed, intdiv($hello['localTime']->toDateTime()->getTimestamp(), 30)), '_token' => $csrf])->assertOk()->assertJson(['authenticated' => true]));
        $this->getJson('/api/v1/me')->assertOk();
        if ($role === 'coordinator') {
            $this->getJson('/api/v1/admin/duplicate-cases')->assertForbidden();
        } else {
            $this->getJson('/api/v1/admin/duplicate-cases')->assertOk();
        }
    }

    public function test_html_validation_does_not_flash_temporary_password_into_session(): void
    {
        $account = $this->account();
        $body = $this->setupBody($account);
        $body['password_confirmation'] = 'mismatched-fixture-password';
        $response = $this->withHeader('Accept', 'text/html')->post('/api/v1/local-test/first-password', $body)->assertStatus(422);
        $response->assertSessionMissing('_old_input.temporaryPassword');
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', end($this->cookies))]);
        self::assertStringNotContainsString(self::TEMP, app('encrypter')->decryptString($row['payload']->getData()));
    }

    public function test_disabled_account_and_wrong_origin_cannot_complete_setup(): void
    {
        $account = $this->account();
        $body = $this->setupBody($account);
        $this->withHeader('Origin', 'https://wrong-origin.invalid')->postJson('/api/v1/local-test/first-password', $body)->assertStatus(419);
        $this->db->selectCollection('users')->updateOne(['_id' => $account['id']], ['$set' => ['account_state' => 'disabled']]);
        $this->assertRejected(401, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        self::assertSame('pending', $this->authority()->selectCollection('local_test_accounts_v1')->findOne(['_id' => $account['id']])['state']);
    }

    public function test_setup_attempts_are_throttled_without_creating_credentials(): void
    {
        $account = $this->account();
        $body = array_replace($this->setupBody($account), ['temporaryPassword' => 'invalid-fixture-temporary-password']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/local-test/first-password', $body)->assertUnauthorized();
        }
        $this->postJson('/api/v1/local-test/first-password', $body)->assertStatus(429)->assertHeader('Retry-After', '60');
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id']]));
    }

    public function test_two_real_processes_cannot_complete_the_same_setup_twice(): void
    {
        $account = $this->account();
        $directory = storage_path('app/private/local-role-race-'.$this->id);
        mkdir($directory, 0700, true);
        $processes = [];
        $gate = $directory.'/go';
        try {
            foreach ([self::NEW, 'alternative-fixture-permanent-only'] as $index => $password) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/local-role-password-worker.php')], base_path(), [
                    'APP_ENV' => 'testing', 'STUDENTITY_DEVELOPMENT' => 'false', 'STUDENTITY_SYNTHETIC_M1' => 'true',
                    'STUDENTITY_HOSTED_M1' => 'false', 'MONGODB_URI' => 'mongodb://127.0.0.1:27017/?replicaSet=rs0',
                ]);
                $process->setInput(json_encode(['scope' => $this->id, 'alias' => $account['alias'], 'temporary' => self::TEMP,
                    'password' => $password, 'index' => $index]));
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            while (! is_file($directory.'/ready0') || ! is_file($directory.'/ready1')) {
                if (microtime(true) > $deadline) {
                    self::fail('Password workers did not reach their bounded barrier.');
                }
                usleep(20000);
            }
            file_put_contents($gate, 'go');
            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                self::assertSame(0, $process->getExitCode(), 'Password worker failed; no secrets printed.');
                $statuses[] = trim($process->getOutput());
            }
            self::assertSame(1, count(array_filter($statuses, fn ($status) => $status === '200')));
            self::assertContains(array_values(array_filter($statuses, fn ($status) => $status !== '200'))[0], ['401', '409']);
            self::assertSame(2, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id']]));
            self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id'], 'invalidated_at' => ['$exists' => false]]));
            self::assertSame(2, (int) $this->db->selectCollection('users')->findOne(['_id' => $account['id']])['security_epoch']);
            self::assertTrue(LocalRoleAccounts::ready($this->db, $account['id']));
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach ([$gate, $directory.'/ready0', $directory.'/ready1'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function test_production_always_disables_local_accounts_even_with_flag_enabled(): void
    {
        $environment = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            self::assertFalse(LocalRoleAccounts::enabled());
        } finally {
            $this->app['env'] = $environment;
        }
    }

    public function test_recovery_hold_prevents_setup_without_partial_password_or_mfa_changes(): void
    {
        $account = $this->account('coordinator');
        $this->authority()->selectCollection('accounts')->updateOne(['_id' => $account['id']], ['$set' => ['recovery_hold' => $this->id]]);
        $this->assertRejected(503, fn () => app(LocalRoleAccountService::class)->finish($account['alias'], self::TEMP, self::NEW));
        self::assertSame(1, $this->db->selectCollection('credentials')->countDocuments(['user_id' => $account['id']]));
        self::assertSame('pending', $this->authority()->selectCollection('local_test_accounts_v1')->findOne(['_id' => $account['id']])['state']);
        self::assertSame(0, $this->authority()->selectCollection('mfa_bootstrap_permits_v1')->countDocuments(['_id' => $account['id']]));
    }

    public function test_html_entry_uses_the_same_encrypted_session_transport_as_api_bootstrap(): void
    {
        $response = $this->get('/')->assertOk();
        $cookie = $this->cookie($response);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{40}\z/', $cookie);
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $this->getJson('/api/v1/local-test/config')->assertOk();
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->owned as $id) {
                foreach ($this->db->selectCollection('user_sessions')->find(['user_id' => $id]) as $row) {
                    $this->authority()->selectCollection('sessions')->deleteOne(['_id' => bin2hex($row['session_digest']->getData())]);
                }
                foreach ($this->db->selectCollection('auth_challenges')->find(['user_id' => $id]) as $row) {
                    $this->authority()->selectCollection('mfa_enrollments_v1')->deleteOne(['_id' => $row['_id']]);
                }
                foreach (['accounts', 'local_test_accounts_v1', 'mfa_bootstrap_permits_v1', 'mfa_credentials_v1'] as $collection) {
                    $this->authority()->selectCollection($collection)->deleteOne(['_id' => $id]);
                }
                foreach (['credentials', 'role_grants', 'user_emails', 'user_sessions', 'auth_challenges'] as $collection) {
                    $this->db->selectCollection($collection)->deleteMany(['user_id' => $id]);
                }
                $this->db->selectCollection('audit_events')->deleteMany(['actor_user_id' => $id]);
                $this->db->selectCollection('users')->deleteOne(['_id' => $id]);
            }
            $this->authority()->selectCollection('local_test_account_controls_v1')->deleteOne(['_id' => $this->id]);
            $this->db->selectCollection('login_limits')->deleteOne(['_id' => 'local-first-password:'.$this->id.':'.hash('sha256', '127.0.0.1')]);
        } finally {
            parent::tearDown();
        }
    }
}
