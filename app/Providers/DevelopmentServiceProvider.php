<?php

namespace App\Providers;

use App\Infrastructure\Database\MongoTransport;
use App\Infrastructure\Development\CreateDevelopmentAccount;
use App\Infrastructure\Development\DevelopmentMailCheck;
use App\Infrastructure\Development\DevelopmentMailTransport;
use App\Infrastructure\Development\InitializeDevelopment;
use App\Infrastructure\Development\InitializeLocalProfiles;
use App\Infrastructure\Verification\LocalVerificationTarget;
use App\Models\DevelopmentAccount;
use Illuminate\Support\ServiceProvider;

final class DevelopmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (config('development.enabled') !== true) {
            return;
        }
        if (config('synthetic_m1.enabled') || config('synthetic_demo.enabled')) {
            throw new \LogicException('Disable legacy synthetic modes before enabling development access.');
        }
        $uri = config('development.uri');
        if (! is_string($uri)) {
            throw new \LogicException('MongoDB connection required.');
        }
        if (! $this->app->environment('local', 'testing')) {
            $url = parse_url((string) config('app.url'));
            if (! MongoTransport::secureUri($uri) || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || ! in_array($url['path'] ?? '', ['', '/'], true) || config('app.debug')) {
                throw new \LogicException('HTTPS, verified MongoDB TLS and debug disabled required.');
            }
        } elseif (! LocalVerificationTarget::allows($uri)) {
            throw new \LogicException('Local rs0 development connection required.');
        }
        $key = config('app.key');
        $bytes = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($bytes) || strlen($bytes) !== 32) {
            throw new \LogicException('Valid application encryption key required.');
        }
        config([
            'database.connections.development' => ['driver' => 'mongodb', 'dsn' => $uri, 'database' => config('development.database'), 'options' => ['serverSelectionTimeoutMS' => 5000, 'connectTimeoutMS' => 5000, 'socketTimeoutMS' => 5000]],
            'auth.guards.development' => ['driver' => 'session', 'provider' => 'development_accounts'],
            'auth.providers.development_accounts' => ['driver' => 'eloquent', 'model' => DevelopmentAccount::class],
            'auth.defaults.guard' => 'development',
            'session.driver' => 'mongodb', 'session.connection' => 'development', 'session.table' => 'development_sessions',
            'session.lifetime' => 30, 'session.encrypt' => true, 'session.serialization' => 'json',
            'session.cookie' => 'studentity_development_session', 'session.http_only' => true, 'session.same_site' => 'lax',
            'session.secure' => ! $this->app->environment('local', 'testing'), 'session.domain' => null,
        ]);
    }

    public function boot(): void
    {
        if (config('development.enabled') !== true) {
            return;
        }
        $this->app->make('mail.manager')->extend('development_resend', fn () => DevelopmentMailTransport::make());
        $this->loadRoutesFrom(base_path('routes/development.php'));
        if ($this->app->runningInConsole()) {
            $this->commands([InitializeDevelopment::class, CreateDevelopmentAccount::class, DevelopmentMailCheck::class, InitializeLocalProfiles::class]);
        }
    }
}
