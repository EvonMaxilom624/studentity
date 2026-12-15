<?php

namespace Tests\Unit;

use App\Infrastructure\SyntheticM1\RequireSyntheticRuntime;
use App\Infrastructure\SyntheticM1\SyntheticRuntime;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SyntheticRuntimePolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'production');
        config(['synthetic_m1.enabled' => true, 'synthetic_m1.hosted' => true,
            'synthetic_m1.uri' => 'mongodb+srv://database.example.invalid/',
            'app.url' => 'https://studentity.onrender.com']);
        foreach (['mfa_key', 'authentication_key', 'registration_key'] as $name) {
            config(['synthetic_m1.'.$name => 'base64:'.base64_encode(random_bytes(32))]);
        }
    }

    public function test_explicit_secure_hosted_configuration_is_admitted(): void
    {
        SyntheticRuntime::assertConfiguration();
        RequireSyntheticRuntime::admit(Request::create('https://studentity.onrender.com/api/v1/me', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.8']));
        self::assertTrue(SyntheticRuntime::allowed());
    }

    #[DataProvider('unsafeUris')]
    public function test_insecure_or_ambiguous_database_transport_is_rejected(string $uri): void
    {
        config(['synthetic_m1.uri' => $uri]);
        $this->expectException(\LogicException::class);
        SyntheticRuntime::assertConfiguration();
    }

    public static function unsafeUris(): array
    {
        return [['mongodb://remote.example.invalid/'], ['mongodb+srv://remote.example.invalid/?tls=false'],
            ['mongodb+srv://remote.example.invalid/?tlsInsecure=true'], ['mongodb://remote.example.invalid/?tls=true&tls=false'],
            ['mongodb+srv://remote.example.invalid/?tlsAllowInvalidHostnames=true'],
            ['mongodb+srv://remote.example.invalid/?tlsAllowInvalidCertificates=true'],
            ['mongodb+srv://remote.example.invalid/?%74ls=false'], ['mongodb+srv:///']];
    }

    public function test_hosted_opt_in_missing_keys_and_plain_http_remain_denied(): void
    {
        config(['synthetic_m1.hosted' => false]);
        self::assertFalse(SyntheticRuntime::allowed());
        config(['synthetic_m1.hosted' => true, 'app.url' => 'http://studentity.onrender.com']);
        self::assertFalse(SyntheticRuntime::allowed());
        config(['app.url' => 'https://studentity.onrender.com', 'synthetic_m1.registration_key' => null]);
        self::assertFalse(SyntheticRuntime::allowed());
    }

    #[DataProvider('unsafeUrls')]
    public function test_hosted_application_url_is_a_single_https_origin(string $url): void
    {
        config(['app.url' => $url]);
        self::assertFalse(SyntheticRuntime::allowed());
    }

    public static function unsafeUrls(): array
    {
        return [['http://studentity.onrender.com'], ['https://user@studentity.onrender.com'],
            ['https://studentity.onrender.com/path'], ['https://studentity.onrender.com/?x=1'], ['https://127.0.0.1']];
    }

    public function test_hosted_keys_cannot_share_one_secret(): void
    {
        config(['synthetic_m1.mfa_key' => config('synthetic_m1.authentication_key')]);
        self::assertFalse(SyntheticRuntime::allowed());
    }

    public function test_different_encodings_cannot_reuse_the_same_key_material(): void
    {
        config(['synthetic_m1.mfa_key' => config('synthetic_m1.authentication_key')."\n"]);
        self::assertFalse(SyntheticRuntime::allowed());
    }

    public function test_app_encryption_key_cannot_be_reused_for_protocol_proofs(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        config(['synthetic_m1.mfa_key' => config('app.key')]);
        self::assertFalse(SyntheticRuntime::allowed());
    }

    public function test_forged_host_is_rejected_before_database_access(): void
    {
        try {
            RequireSyntheticRuntime::admit(Request::create('https://foreign.example.invalid/api/v1/me'));
            self::fail('Foreign host admitted');
        } catch (HttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
    }

    public function test_cross_origin_is_rejected_before_database_access(): void
    {
        $r = Request::create('https://studentity.onrender.com/api/v1/me');
        $r->headers->set('Origin', 'https://foreign.example.invalid');
        try {
            RequireSyntheticRuntime::admit($r);
            self::fail('Foreign origin admitted');
        } catch (HttpException $e) {
            self::assertSame(419, $e->getStatusCode());
        }
    }

    public function test_local_opt_in_cannot_select_a_remote_database(): void
    {
        $this->app->instance('env', 'testing');
        self::assertFalse(SyntheticRuntime::allowed());
        config(['synthetic_m1.uri' => 'mongodb://127.0.0.1:27017/?replicaSet=rs0']);
        self::assertTrue(SyntheticRuntime::allowed());
    }
}
