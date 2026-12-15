<?php

namespace Tests\Feature;

use App\Infrastructure\SyntheticDemo\DemoController;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationCrypto;
use App\Infrastructure\SyntheticM1\SyntheticRegistrationService;
use App\Infrastructure\SyntheticM1\SyntheticStaffAccess;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class StudentWorkspaceBoundaryTest extends TestCase
{
    public function test_connected_workspace_is_the_main_page_when_explicitly_enabled(): void
    {
        config(['synthetic_demo.enabled' => true]);
        $this->get('/')->assertOk()->assertSee('Student workspace')->assertSee('student-demo-');
        $this->get('/demo')->assertRedirect('/');
        $this->get('/preview')->assertOk()->assertSee('M0 Foundation');
    }

    public function test_hosted_bootstrap_explicitly_reports_unavailable_delivery(): void
    {
        $this->app->instance('env', 'production');
        $request = Request::create('/');
        $request->setLaravelSession(new Store('boundary', new ArraySessionHandler(60)));
        $response = (new DemoController)->bootstrap($request);
        $data = $response->getData(true);
        self::assertArrayHasKey('verificationChannel', $data);
        self::assertSame('unavailable', $data['verificationChannel']);
    }

    public function test_hosted_registration_rejects_before_private_state_is_touched(): void
    {
        $this->app->instance('env', 'production');
        $this->app->bind(SyntheticStaffAccess::class,
            fn () => throw new \RuntimeException('PRIVATE-STATE-MUST-NOT-BE-TOUCHED'));
        try {
            (new DemoController)->register(Request::create('/', 'POST'), app(SyntheticRegistrationService::class));
            self::fail('Unconfigured hosted delivery admitted');
        } catch (HttpException $e) {
            self::assertSame(503, $e->getStatusCode());
        }
    }

    public function test_hosted_mailbox_rejects_before_accessing_session_secrets(): void
    {
        $this->app->instance('env', 'production');
        $request = Request::create('/api/v1/demo/verification-code');
        $request->setLaravelSession(new class('boundary', new ArraySessionHandler(60)) extends Store
        {
            public function get($key, $default = null)
            {
                throw new \RuntimeException('SESSION-SECRET-CANARY');
            }
        });
        try {
            (new DemoController)->code($request, app(SyntheticRegistrationCrypto::class));
            self::fail('Hosted mailbox admitted');
        } catch (HttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
    }
}
