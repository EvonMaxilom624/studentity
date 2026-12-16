<?php

namespace Tests\Support;

use App\Infrastructure\Development\DevelopmentSchema;
use App\Models\DevelopmentAccount;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

trait DevelopmentBrowser
{
    protected array $previous = [];

    protected array $sessions = [];

    protected string $accountId;

    protected $database;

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

    protected function callBrowser(string $method, string $url, array $data = [])
    {
        $response = $this->json($method, $url, $data);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        }
        $this->sessions[] = app('session')->driver()->getId();

        return $response;
    }

    protected function token(): string
    {
        $this->callBrowser('GET', '/sanctum/csrf-cookie')->assertNoContent();

        return app('session')->driver()->token();
    }

    protected function login(): void
    {
        $this->callBrowser('POST', '/api/v1/development/login', ['email' => $this->accountId.'@reviewer.invalid',
            'password' => 'Authorized-reviewer-test-password!', '_token' => $this->token()])->assertOk();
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
