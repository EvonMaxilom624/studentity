<?php

namespace Tests\Feature;

use App\Infrastructure\Development\DevelopmentSchema;
use App\Models\DevelopmentAccount;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use MongoDB\Database;
use Tests\TestCase;

/** Real local MongoDB; temporary authorized reviewer account, never student data. */
final class DevelopmentAccessTest extends TestCase
{
    private array $previous = [];

    private array $sessions = [];

    private string $accountId;

    private $database;

    protected function setUp(): void
    {
        $env = Env::getRepository();
        foreach (['STUDENTITY_DEVELOPMENT' => 'true', 'DEVELOPMENT_DATABASE' => 'studentity_development_test',
            'STUDENTITY_SYNTHETIC_M1' => 'false', 'STUDENTITY_STUDENT_DEMO' => 'false'] as $key => $value) {
            $this->previous[$key] = $env->get($key);
            $env->set($key, $value);
        }
        parent::setUp();
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->database = app('db')->connection('development')->getDatabase();
        DevelopmentSchema::initialize($this->database);
        $this->accountId = (string) Str::uuid();
        config(['development.throttle_namespace' => $this->accountId]);
        DevelopmentAccount::forceCreate(['_id' => $this->accountId, 'email' => $this->accountId.'@reviewer.invalid',
            'password' => Hash::make('Authorized-reviewer-test-password!'), 'role' => 'reviewer', 'enabled' => true]);
        $this->withCredentials();
    }

    private function callBrowser(string $method, string $url, array $data = [])
    {
        $response = $this->json($method, $url, $data);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        }
        $this->sessions[] = app('session')->driver()->getId();

        return $response;
    }

    private function token(): string
    {
        $this->callBrowser('GET', '/sanctum/csrf-cookie')->assertNoContent();

        return app('session')->driver()->token();
    }

    private function login(): void
    {
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid',
            'password' => 'Authorized-reviewer-test-password!', '_token' => $this->token()])->assertOk();
    }

    public function test_anonymous_access_and_legacy_business_surfaces_are_denied(): void
    {
        $this->callBrowser('GET', '/api/v1/development/me')->assertUnauthorized();
        $this->getJson('/synthetic/m1')->assertNotFound();
        $this->getJson('/api/v1/auth/registrations')->assertNotFound();
        $this->getJson('/storage/private-file')->assertNotFound();
    }

    public function test_login_requires_real_csrf_and_valid_credentials(): void
    {
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid', 'password' => 'wrong'])->assertStatus(419);
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid', 'password' => 'wrong', '_token' => $this->token()])->assertUnauthorized();
        $this->login();
        $this->callBrowser('GET', '/api/v1/development/me')->assertOk()->assertJsonPath('user.role', 'reviewer')->assertJsonMissingPath('user.password');
    }

    public function test_mongodb_persists_encrypted_sessions_and_logout_revokes_them(): void
    {
        $this->login();
        $id = app('session')->driver()->getId();
        $row = $this->database->selectCollection('development_sessions')->findOne(['_id' => $id]);
        self::assertNotNull($row);
        self::assertStringNotContainsString($this->accountId, $row['payload']->getData());
        $this->callBrowser('GET', '/api/v1/development/status')->assertOk()->assertJsonPath('database.connected', true)->assertJsonPath('database.studentRecords', 0);
        $this->callBrowser('DELETE', '/api/v1/development/session', ['_token' => app('session')->driver()->token()])->assertOk();
        self::assertNull($this->database->selectCollection('development_sessions')->findOne(['_id' => $id]));
        $this->callBrowser('GET', '/api/v1/development/me')->assertUnauthorized();
    }

    public function test_disable_takes_effect_and_reviewer_gets_no_university_admin_access(): void
    {
        $this->login();
        $this->postJson('/api/v1/admin/coordinator-invitations')->assertNotFound();
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$set' => ['enabled' => false]]);
        $this->callBrowser('GET', '/api/v1/development/me')->assertUnauthorized();
    }

    public function test_login_throttle_is_shared_and_role_injection_is_rejected(): void
    {
        $token = $this->token();
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid', 'password' => 'wrong', 'role' => 'developer', '_token' => $token])->assertStatus(422);
        for ($i = 0; $i < 5; $i++) {
            $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid', 'password' => 'wrong', '_token' => $token])->assertUnauthorized();
        }
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid', 'password' => 'Authorized-reviewer-test-password!', '_token' => $token])->assertStatus(429);
    }

    public function test_bootstrap_never_reactivates_or_overwrites_an_existing_account(): void
    {
        $this->database->selectCollection('development_accounts')->updateOne(['_id' => $this->accountId], ['$set' => ['enabled' => false]]);
        $before = $this->database->selectCollection('development_accounts')->findOne(['_id' => $this->accountId]);
        config(['development.bootstrap_email' => $before['email'], 'development.bootstrap_password_hash' => password_hash('Different-long-password!', PASSWORD_BCRYPT, ['cost' => 12])]);
        $this->artisan('development:account', ['--bootstrap' => true])->assertExitCode(0);
        $after = $this->database->selectCollection('development_accounts')->findOne(['_id' => $this->accountId]);
        self::assertSame($before['password'], $after['password']);
        self::assertFalse($after['enabled']);
        self::assertSame('reviewer', $after['role']);
    }

    public function test_schema_initialization_rejects_the_accepted_m0_namespace_before_writes(): void
    {
        $this->expectException(\LogicException::class);
        DevelopmentSchema::initialize(new Database($this->database->getManager(), 'studentity_test_m0'));
    }

    public function test_a_stale_in_flight_session_write_cannot_undo_logout(): void
    {
        $this->login();
        $id = app('session')->driver()->getId();
        $cookie = $this->unencryptedCookies[config('session.cookie')];
        $row = $this->database->selectCollection('development_sessions')->findOne(['_id' => $id]);
        $this->callBrowser('DELETE', '/api/v1/development/session', ['_token' => app('session')->driver()->token()])->assertOk();
        // Exact native-handler interleaving: old request had read this encrypted payload;
        // its delayed save recreates the deleted old session after logout has completed.
        app('session')->driver()->getHandler()->write($id, $row['payload']->getData());
        self::assertNotNull($this->database->selectCollection('development_sessions')->findOne(['_id' => $id]));
        app('auth')->forgetGuards();
        $this->withUnencryptedCookie(config('session.cookie'), $cookie);
        $this->callBrowser('GET', '/api/v1/development/me')->assertUnauthorized();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->database && isset($this->accountId)) {
                $this->database->selectCollection('development_accounts')->deleteOne(['_id' => $this->accountId]);
                $this->database->selectCollection('development_sessions')->deleteMany(['_id' => ['$in' => array_values(array_unique($this->sessions))]]);
                $this->database->selectCollection('development_login_limits')->deleteOne(['_id' => $this->accountId.':'.hash('sha256', '127.0.0.1')]);
            }
        } finally {
            parent::tearDown();
            foreach ($this->previous as $key => $value) {
                if ($value === null) {
                    Env::getRepository()->clear($key);
                } else {
                    Env::getRepository()->set($key, $value);
                }
            }
        }
    }
}
