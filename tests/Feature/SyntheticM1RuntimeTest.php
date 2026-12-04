<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Security\MongoAuthorizationRepository;
use App\Infrastructure\SyntheticM1\SyntheticAuthenticationAudit;
use App\Infrastructure\SyntheticM1\SyntheticAuthority;
use App\Infrastructure\SyntheticM1\SyntheticLoginLimiter;
use App\Infrastructure\SyntheticM1\SyntheticSecuritySchema;
use App\Providers\SyntheticM1ServiceProvider;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;
use Tests\TestCase;

final class SyntheticM1RuntimeTest extends TestCase
{
    private string $id;

    private $db;

    private array $cookies = [];

    protected function setUp(): void
    {
        Env::getRepository()->set('STUDENTITY_SYNTHETIC_M1', 'true');
        parent::setUp();
        $this->withCredentials();
        config(['app.url' => 'http://localhost']);
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->db = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_security');
        SyntheticSecuritySchema::check($this->db, true);
        $this->id = (string) Str::uuid();
        config(['synthetic_m1.throttle_namespace' => $this->id, 'synthetic_m1.notice_namespace' => $this->id]);
        $now = new UTCDateTime;
        $this->db->selectCollection('users')->insertOne(['_id' => $this->id, 'kind' => 'student', 'account_state' => 'active', 'system_id' => 'STY-2026-'.strtoupper(substr(str_replace('-', '', $this->id), 0, 8)), 'security_epoch' => new Int64(1), 'created_at' => $now, 'updated_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('user_emails')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'email' => $this->id.'@example.invalid', 'email_normalized' => $this->id.'@example.invalid', 'is_current' => true, 'is_primary' => true, 'verified_at' => $now, 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('credentials')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'credential_type' => 'password', 'secret_hash' => Hash::make('synthetic-password-only'), 'created_at' => $now, 'schema_version' => 1]);
        $this->db->selectCollection('role_grants')->insertOne(['_id' => (string) Str::uuid(), 'user_id' => $this->id, 'role_name' => 'student', 'permission_set' => (object) ['account.read' => true], 'is_active' => true, 'granted_at' => $now, 'schema_version' => 1]);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->id)) {
                $sessions = $this->db->selectCollection('user_sessions')->find(['user_id' => $this->id]);
                $client = new Client(config('synthetic_m1.uri'));
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
                foreach ($sessions as $session) {
                    $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('sessions')->deleteOne(['_id' => bin2hex($session['session_digest']->getData())]);
                }
                foreach (['credentials', 'user_emails', 'role_grants', 'user_sessions'] as $name) {
                    $this->db->selectCollection($name)->deleteMany(['user_id' => $this->id]);
                }
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('accounts')->deleteOne(['_id' => $this->id]);
                $this->db->selectCollection('notice_acknowledgments')->deleteMany(['user_id' => $this->id]);
                $this->db->selectCollection('official_notice_versions')->deleteMany(['version_label' => $this->id]);
                $client->selectDatabase('studentity_synthetic_m1_authority')->selectCollection('notices')->deleteMany(['fixture_owner' => $this->id]);
                $this->db->selectCollection('audit_events')->deleteMany(['actor_user_id' => $this->id]);
                $this->db->selectCollection('users')->deleteOne(['_id' => $this->id]);
                $this->db->selectCollection('login_limits')->deleteOne(['_id' => 'synthetic-login:'.$this->id.':'.hash('sha256', '127.0.0.1')]);
                foreach ($this->cookies as $id) {
                    $client->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->deleteOne(['_id' => hash('sha256', $id)]);
                }
            }
        } finally {
            Env::getRepository()->clear('STUDENTITY_SYNTHETIC_M1');
            parent::tearDown();
        }
    }

    private function cookie($response): string
    {
        $id = $response->getCookie('studentity_synthetic_m1')->getValue();
        $this->cookies[] = $id;
        $this->withCookie('studentity_synthetic_m1', $id);

        return $id;
    }

    private function signIn(): array
    {
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $old = $this->cookie($response);
        $handler = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1');
        $row = $handler->findOne(['_id' => hash('sha256', $old)]);
        $json = json_decode(app('encrypter')->decryptString($row['payload']->getData()), true);
        $token = json_decode($json['payload_json'], true)['_token'];
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertOk()->assertJsonStructure(['authenticated', 'mfaPending']);
        $id = $this->cookie($response);
        self::assertNotSame($old, $id);
        $row = $handler->findOne(['_id' => hash('sha256', $id)]);
        $json = json_decode(app('encrypter')->decryptString($row['payload']->getData()), true);
        $newToken = json_decode($json['payload_json'], true)['_token'];
        self::assertNotSame($token, $newToken);

        return [$id, $newToken, $old];
    }

    public function test_registered_routes_require_cookie_auth_and_real_csrf(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken('synthetic-bearer-rejected')->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only'])->assertStatus(419);
    }

    public function test_login_rotates_and_logout_revokes_on_registered_routes(): void
    {
        [$id,$token,$old] = $this->signIn();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->id)->assertJsonMissingPath('security_epoch');
        $this->deleteJson('/api/v1/auth/sessions/current', ['_token' => $token])->assertOk();
        $this->withCookie('studentity_synthetic_m1', $id)->getJson('/api/v1/me')->assertStatus(409);
        $this->withCookie('studentity_synthetic_m1', $old)->getJson('/api/v1/me')->assertStatus(409);
    }

    public function test_current_grants_and_independent_synthetic_revoke_prevent_restored_access(): void
    {
        [$id] = $this->signIn();
        $this->getJson('/api/v1/me')->assertOk();
        $context = app(MongoAuthorizationRepository::class)->context($this->id, hash('sha256', $id));
        app(SyntheticAuthority::class)->revoke($this->id, $context->sessionDigest);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_grant_changes_and_disabled_accounts_are_denied_without_relogin(): void
    {
        [$id] = $this->signIn();
        $this->getJson('/api/v1/me')->assertOk();
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => false]]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => true]]);
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['account_state' => 'disabled']]);
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_foreign_and_malformed_session_cookies_cannot_create_authenticated_state(): void
    {
        $this->withCookie('studentity_synthetic_m1', str_repeat('f', 40))->getJson('/api/v1/me')->assertStatus(409);
        $this->withCookie('studentity_synthetic_m1', 'malformed')->getJson('/api/v1/me')->assertStatus(409);
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_scoped_staff_without_mfa_cannot_use_account_endpoint(): void
    {
        $this->db->selectCollection('users')->updateOne(['_id' => $this->id], ['$set' => ['kind' => 'coordinator'], '$unset' => ['system_id' => '']]);
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['role_name' => 'coordinator', 'program_id' => (string) Str::uuid()]]);
        [$id] = $this->signIn();
        $this->getJson('/api/v1/me')->assertForbidden();
        // Fixture simulates a verified second factor; actual MFA verification is IAM-04.
        $this->db->selectCollection('user_sessions')->updateOne(['user_id' => $this->id], ['$set' => ['mfa_verified_at' => new UTCDateTime]]);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('systemId', null)->assertJsonPath('effectiveRoles.0', 'coordinator');
    }

    public function test_shared_throttle_is_enforced_across_limiter_instances(): void
    {
        $key = 'synthetic-login:'.$this->id.':'.hash('sha256', '127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue((new SyntheticLoginLimiter($this->db))->attempt($key));
        }
        self::assertFalse((new SyntheticLoginLimiter($this->db))->attempt($key));
    }

    public function test_authentication_audit_failure_rolls_back_the_security_session(): void
    {
        $this->app->bind(SyntheticAuthenticationAudit::class, fn () => new class extends SyntheticAuthenticationAudit
        {
            public function record(Database $database, bool $allowed, ?string $actor, ?Session $session = null): void
            {
                throw new \RuntimeException('synthetic-audit-secret-must-not-leak');
            }
        });
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $id = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $id)]);
        $token = json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
        $response = $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertStatus(500);
        self::assertStringNotContainsString('synthetic-audit-secret', $response->getContent());
        self::assertSame(0, $this->db->selectCollection('user_sessions')->countDocuments(['user_id' => $this->id]));
    }

    public function test_new_login_cannot_bless_old_epoch_against_a_newer_independent_checkpoint(): void
    {
        [$id] = $this->signIn();
        $authority = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_authority');
        $authority->selectCollection('accounts')->updateOne(['_id' => $this->id], ['$set' => ['epoch' => 2]]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        // New browser, application DB still at the restored old epoch.
        $this->withCookie('studentity_synthetic_m1', '');
        $response = $this->get('/sanctum/csrf-cookie');
        // Empty/unknown cookie is rejected rather than implicitly issued.
        $response->assertStatus(409);
        $this->defaultCookies = [];
        $response = $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $new = $this->cookie($response);
        $row = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_sessions')->selectCollection('envelopes_v1')->findOne(['_id' => hash('sha256', $new)]);
        $token = json_decode(json_decode(app('encrypter')->decryptString($row['payload']->getData()), true)['payload_json'], true)['_token'];
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertStatus(503);
    }

    public function test_exact_current_notice_acknowledgment_is_idempotent_and_never_implies_consent(): void
    {
        [$id,$token] = $this->signIn();
        $authority = (new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_synthetic_m1_authority');
        foreach (['privacy_notice', 'terms'] as $kind) {
            $version = (string) Str::uuid();
            $hash = hash('sha256', 'SYNTHETIC DRAFT TEXT '.$kind.$this->id, true);
            $this->db->selectCollection('official_notice_versions')->insertOne(['_id' => $version, 'document_kind' => $kind, 'version_label' => $this->id,
                'content_hash' => new Binary($hash), 'effective_at' => new UTCDateTime((time() - 10) * 1000),
                'approval_id' => (string) Str::uuid(), 'stored_object_id' => (string) Str::uuid(), 'status' => 'active', 'schema_version' => 1]);
            $authority->selectCollection('notices')->updateOne(['_id' => $this->id.':'.$kind], ['$set' => ['version_id' => $version, 'content_hash' => bin2hex($hash), 'fixture_owner' => $this->id]], ['upsert' => true]);
        }
        $body = ['noticeVersion' => $this->id, 'termsVersion' => $this->id, 'acknowledged' => true, '_token' => $token];
        $this->postJson('/api/v1/me/notice-acknowledgments', $body)->assertOk();
        $this->postJson('/api/v1/me/notice-acknowledgments', $body)->assertOk();
        self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
        self::assertSame(0, $this->db->selectCollection('processing_consents')->countDocuments(['user_id' => $this->id]));
        $body['termsVersion'] = 'unapproved-old-version';
        $this->postJson('/api/v1/me/notice-acknowledgments', $body)->assertStatus(409);
        self::assertSame(2, $this->db->selectCollection('notice_acknowledgments')->countDocuments(['user_id' => $this->id]));
    }

    public function test_logout_does_not_require_a_current_business_permission_or_completed_mfa(): void
    {
        [$id,$token] = $this->signIn();
        $this->db->selectCollection('role_grants')->updateOne(['user_id' => $this->id], ['$set' => ['is_active' => false]]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->deleteJson('/api/v1/auth/sessions/current', ['_token' => $token])->assertOk();
    }

    public function test_reauthentication_cannot_rotate_away_a_still_authorized_old_session(): void
    {
        [$id,$token] = $this->signIn();
        $this->postJson('/api/v1/auth/sessions/password', ['identifier' => $this->id.'@example.invalid', 'password' => 'synthetic-password-only', '_token' => $token])->assertStatus(409);
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_initializer_refuses_an_accepted_m0_database_before_any_metadata_write(): void
    {
        $this->expectException(SecurityStateUnavailable::class);
        SyntheticSecuritySchema::check((new Client(config('synthetic_m1.uri')))->selectDatabase('studentity_test_m0'), true);
    }

    public function test_runtime_rejects_non_loopback_clients(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.25'])->getJson('/api/v1/me')->assertNotFound();
    }

    public function test_opt_in_cannot_enable_the_synthetic_provider_in_production(): void
    {
        $this->app->instance('env', 'production');
        try {
            $this->expectException(\LogicException::class);
            (new SyntheticM1ServiceProvider($this->app))->register();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_forged_origin_is_rejected_even_with_a_valid_cookie_and_csrf_token(): void
    {
        [$id,$token] = $this->signIn();
        $this->deleteJson('/api/v1/auth/sessions/current', ['_token' => $token], ['Origin' => 'https://attacker.invalid'])->assertStatus(419);
        $this->getJson('/api/v1/me')->assertOk();
    }
}
