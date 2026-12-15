<?php

namespace App\Providers;

use App\Infrastructure\SyntheticDemo\InitializeDemo;
use App\Infrastructure\SyntheticM1\SyntheticRuntime;
use App\Infrastructure\SyntheticM1\SyntheticSessionStart;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use MongoDB\Client;

final class SyntheticDemoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (config('synthetic_demo.enabled') !== true) {
            return;
        }
        if (! SyntheticRuntime::allowed()) {
            throw new \LogicException('Student workspace runtime unavailable.');
        }
        $this->app->bind(StartSession::class, function ($app) {
            if (request()->is('demo/start')) {
                request()->cookies->remove('studentity_synthetic_m1');
            }

            return new SyntheticSessionStart($app->make(SessionManager::class),
                (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.sessions')), $app['encrypter'], fn () => bin2hex(random_bytes(20)));
        });
        config(['synthetic_m1.notice_namespace' => config('synthetic_demo.namespace'), 'synthetic_m1.throttle_namespace' => config('synthetic_demo.namespace')]);
    }

    public function boot(): void
    {
        if (config('synthetic_demo.enabled') !== true) {
            return;
        }
        $this->commands([InitializeDemo::class]);
        Route::middleware('web')->group(base_path('routes/synthetic-demo.php'));
    }
}
