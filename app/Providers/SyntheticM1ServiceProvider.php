<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identifiers\SystemIdIssuer;
use App\Domain\Security\SecurityStateAuthority;
use App\Infrastructure\SyntheticM1\InitializeSyntheticM1;
use App\Infrastructure\SyntheticM1\SyntheticAuthority;
use App\Infrastructure\SyntheticM1\SyntheticCredentialProvider;
use App\Infrastructure\SyntheticM1\SyntheticSessionStart;
use App\Infrastructure\SyntheticM1\SyntheticSystemIdIssuer;
use App\Models\AuthenticatedUser;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use MongoDB\Client;

final class SyntheticM1ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (config('synthetic_m1.enabled') !== true) {
            return;
        }
        // Allow local/testing environments OR production with hosted demo database configured.
        $isLocalEnvironment = $this->app->environment('local', 'testing');
        $isHostedDemo = $this->app->environment('production') && env('STUDENTITY_DEMO_HOSTED_MONGODB', false) === true;
        if (! ($isLocalEnvironment || $isHostedDemo)) {
            throw new \LogicException('Synthetic M1 requires local/testing or production with STUDENTITY_DEMO_HOSTED_MONGODB=true.');
        }
        foreach (['database' => 'studentity_synthetic_m1_security', 'sessions' => 'studentity_synthetic_m1_sessions', 'authority' => 'studentity_synthetic_m1_authority'] as $key => $expected) {
            if (config('synthetic_m1.'.$key) !== $expected) {
                throw new \LogicException('Isolated synthetic database required.');
            }
        }
        if (! $isHostedDemo && ! str_contains(config('synthetic_m1.uri'), 'replicaSet=rs0')) {
            throw new \LogicException('Local rs0 required.');
        }
        config(['database.connections.mongodb.database' => config('synthetic_m1.database'),
            'database.connections.mongodb.dsn' => config('synthetic_m1.uri'),
            'auth.providers.users.driver' => 'synthetic-m1', 'session.driver' => 'array',
            'session.cookie' => 'studentity_synthetic_m1', 'session.serialization' => 'json']);
        $this->app->bind(SystemIdIssuer::class, fn ($app) => new SyntheticSystemIdIssuer($app['db']->connection('mongodb')->getDatabase()));
        $this->app->singleton(SyntheticAuthority::class, fn () => new SyntheticAuthority((new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.authority'))));
        $this->app->bind(SecurityStateAuthority::class, fn ($app) => $app->make(SyntheticAuthority::class));
        $this->app->bind(StartSession::class, fn ($app) => request()->is('api/v1/*', 'sanctum/csrf-cookie')
            ? new SyntheticSessionStart($app->make(SessionManager::class), (new Client(config('synthetic_m1.uri')))->selectDatabase(config('synthetic_m1.sessions')), $app['encrypter'], fn () => bin2hex(random_bytes(20)))
            : new StartSession($app->make(SessionManager::class)));
    }

    public function boot(): void
    {
        if (config('synthetic_m1.enabled') !== true) {
            return;
        }
        $this->commands([InitializeSyntheticM1::class]);
        Auth::provider('synthetic-m1', fn ($app) => new SyntheticCredentialProvider($app['hash'], AuthenticatedUser::class));
        Route::middleware('web')->group(base_path('routes/synthetic-m1.php'));
    }
}
