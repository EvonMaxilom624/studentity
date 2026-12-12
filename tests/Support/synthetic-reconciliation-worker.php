<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    if (! app()->environment('testing') || config('synthetic_m1.enabled') !== true
        || ! Str::isUuid($input['namespace'] ?? '') || ! Str::isUuid($input['barrier'] ?? '') || ! Str::isUuid($input['case'] ?? '')
        || ! in_array($input['operation'] ?? '', ['lost-email', 'privileged'], true)) {
        throw new RuntimeException('Worker refused.');
    }
    config(['app.url' => 'http://localhost', 'synthetic_m1.throttle_namespace' => $input['namespace'],
        'synthetic_m1.authentication_key' => $input['authKey'], 'synthetic_m1.mfa_key' => $input['mfaKey']]);
    $app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $kernel = $app->make(HttpKernel::class);
    $server = ['HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost'];
    $csrfRequest = Request::create('/sanctum/csrf-cookie', 'GET', [], [], [], $server);
    $csrfResponse = $kernel->handle($csrfRequest);
    if ($csrfResponse->getStatusCode() !== 204) {
        throw new RuntimeException('CSRF setup failed.');
    }
    $cookies = [];
    foreach ($csrfResponse->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $csrf = $csrfRequest->session()->token();
    $digest = hash('sha256', $csrfRequest->session()->getId());
    // Announce exact anonymous envelope ownership before waiting/competing.
    echo json_encode(['ready' => true, 'sessionDigest' => $digest], JSON_THROW_ON_ERROR)."\n";
    flush();
    $kernel->terminate($csrfRequest, $csrfResponse);
    $barriers = app('db')->connection('mongodb')->getDatabase()->selectCollection('recovery_test_barriers');
    $barriers->updateOne(['_id' => $input['barrier']], ['$inc' => ['ready' => 1]]);
    $until = microtime(true) + 8;
    while (($barriers->findOne(['_id' => $input['barrier']])['ready'] ?? 0) < 2) {
        if (microtime(true) >= $until) {
            throw new RuntimeException('Worker deadline.');
        }
        usleep(10000);
    }
    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    $body = ['caseId' => $input['case'], 'token' => str_repeat('a', 64), '_token' => $csrf]
        + ($input['operation'] === 'lost-email' ? ['newPassword' => 'synthetic-reconcile-password'] : ['oneTimeCode' => '123456']);
    $request = Request::create('/api/v1/auth/'.$input['operation'].'-recovery-reconciliations', 'POST', [], $cookies, [],
        $server + ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    $data = json_decode($response->getContent(), true, 16, JSON_THROW_ON_ERROR);
    $result = ['status' => $response->getStatusCode(), 'correlation' => $data['correlationId'] ?? null,
        'retryAfter' => $response->headers->get('Retry-After'), 'cookieCount' => count($response->headers->getCookies()),
        'noStore' => str_contains((string) $response->headers->get('Cache-Control'), 'no-store'),
        'secretLeaked' => str_contains($response->getContent(), $body['token']) || str_contains($response->getContent(), $body[$input['operation'] === 'lost-email' ? 'newPassword' : 'oneTimeCode'])];
    $kernel->terminate($request, $response);
    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    $me = Request::create('/api/v1/me', 'GET', [], $cookies, [], $server);
    $meResponse = $kernel->handle($me);
    $result['meStatus'] = $meResponse->getStatusCode();
    $kernel->terminate($me, $meResponse);
    echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'type' => $error::class], JSON_THROW_ON_ERROR)."\n";
}
