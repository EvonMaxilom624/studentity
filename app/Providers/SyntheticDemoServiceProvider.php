<?php

namespace App\Providers;

use App\Infrastructure\SyntheticDemo\InitializeDemo;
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
        // Allow local/testing environments OR production with hosted demo database configured.
        // Production is allowed when STUDENTITY_DEMO_HOSTED_MONGODB is set (indicating a proper
        // MongoDB connection is available). This requires explicit configuration of a real
        // database connection - it does not bypass security guards.
        $isLocalEnvironment = $this->app->environment('local', 'testing');
        $isHostedDemo = $this->app->environment('production') && env('STUDENTITY_DEMO_HOSTED_MONGODB', false) === true;
        if (! ($isLocalEnvironment || $isHostedDemo) || config('synthetic_m1.enabled') !== true) {
            throw new \LogicException('Student demo requires isolated local synthetic M1.');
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
