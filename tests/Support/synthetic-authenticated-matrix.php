<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

trait SyntheticAuthenticatedErrorMatrix
{
    private function authenticatedErrorMatrix(string $principal): void
    {
        config(['synthetic_m1.registration_key' => 'base64:'.base64_encode(random_bytes(32)), 'synthetic_m1.authentication_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $canary = 'SYNTHETIC-PRIVATE-MATRIX-'.Str::uuid();
        $messages = [];
        Log::listen(function (MessageLogged $event) use (&$messages): void {
            $messages[] = json_encode([$event->message, $event->context]);
        });
        $rows = [];
        foreach ($this->app['router']->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || ! in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[^}]+\}/', (string) Str::uuid(), $route->uri());
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS', 'DELETE']) as $method) {
                if ($method === 'GET' && $route->uri() === 'api/v1/me') {
                    continue;
                }
                if ($method === 'GET') {
                    $uri .= '?unexpected='.rawurlencode($canary);
                }
                // Valid session/CSRF, invalid closed payload: this must reach beyond authentication.
                $payload = ['password' => $canary, 'token' => $canary, 'oneTimeCode' => $canary, 'privateKey' => $canary, 'rawDocument' => $canary, '_token' => $this->csrf()];
                $response = $this->json($method, $uri, $payload);
                self::assertContains($response->status(), [403, 404, 409, 422, 503], $principal.' '.$method.' '.$uri);
                self::assertStringContainsString('application/problem+json', (string) $response->headers->get('Content-Type'));
                self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                $messages[] = $response->getContent();
                $rows[] = ['principal' => $principal, 'method' => $method, 'route' => $route->uri(), 'status' => $response->status()];
            }
        }
        self::assertGreaterThanOrEqual(10, count($rows));
        $this->getJson('/api/v1/me')->assertOk();
        foreach ($messages as $message) {
            foreach ([$canary, 'secret_hash', 'encrypted_secret', 'vendor/laravel'] as $secret) {
                self::assertStringNotContainsString($secret, $message);
            }
        }
        $directory = storage_path('app/private/authenticated-error-matrix');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($directory.'/'.$this->id.'.json', json_encode(['scope' => 'authenticated closed-input/lookup boundary, not all transaction faults', 'rows' => $rows], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
