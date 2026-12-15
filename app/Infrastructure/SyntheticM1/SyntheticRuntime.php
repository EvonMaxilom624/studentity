<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\SecurityStateUnavailable;
use App\Infrastructure\Verification\LocalVerificationTarget;
use MongoDB\Database;
use MongoDB\Driver\ReadPreference;

/** Explicit synthetic-only composition; never an institutional acceptance grant. */
final class SyntheticRuntime
{
    public static function hosted(): bool
    {
        return app()->environment('production') && config('synthetic_m1.hosted') === true;
    }

    public static function allowed(): bool
    {
        try {
            self::assertConfiguration();

            return true;
        } catch (\LogicException) {
            return false;
        }
    }

    public static function assertConfiguration(): void
    {
        if (config('synthetic_m1.enabled') !== true) {
            throw new \LogicException('Synthetic M1 is disabled.');
        }
        $uri = config('synthetic_m1.uri');
        if (app()->environment('local', 'testing')) {
            if (! LocalVerificationTarget::allows($uri)) {
                throw new \LogicException('Local synthetic rs0 required.');
            }

            return;
        }
        $url = parse_url((string) config('app.url'));
        if (! self::hosted() || ! is_string($uri) || ! self::secureMongoUri($uri)
            || ! is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host'])
            || (isset($url['user']) || isset($url['pass'])) || isset($url['query']) || isset($url['fragment'])
            || ! in_array($url['path'] ?? '', ['', '/'], true)
            || in_array($url['host'], ['localhost', '127.0.0.1', '::1'], true)) {
            throw new \LogicException('Explicit HTTPS and TLS hosted configuration required.');
        }
        $appKey = config('app.key');
        $appKey = is_string($appKey) && str_starts_with($appKey, 'base64:')
            ? base64_decode(substr($appKey, 7), true) : $appKey;
        if (! is_string($appKey) || strlen($appKey) !== 32) {
            throw new \LogicException('Hosted application encryption key required.');
        }
        $keys = [$appKey];
        foreach (['mfa_key', 'authentication_key', 'registration_key'] as $name) {
            $key = config('synthetic_m1.'.$name);
            if (! is_string($key) || ! str_starts_with($key, 'base64:') || strlen(base64_decode(substr($key, 7), true) ?: '') !== 32) {
                throw new \LogicException('Dedicated hosted security keys required.');
            }
            $bytes = base64_decode(substr($key, 7), true);
            if (base64_encode($bytes) !== substr($key, 7)) {
                throw new \LogicException('Canonical dedicated keys required.');
            }
            $keys[] = $bytes;
        }
        if (count(array_unique($keys)) !== 4) {
            throw new \LogicException('Distinct hosted security keys required.');
        }
    }

    private static function secureMongoUri(string $uri): bool
    {
        if (! str_starts_with($uri, 'mongodb://') && ! str_starts_with($uri, 'mongodb+srv://')) {
            return false;
        }
        if (! preg_match('~\Amongodb(?:\+srv)?://[^/?#]+(?:/[^?#]*)?(?:\?[^#]*)?\z~D', $uri)) {
            return false;
        }
        $tls = str_starts_with($uri, 'mongodb+srv://');
        $seen = [];
        foreach (explode('&', explode('?', $uri, 2)[1] ?? '') as $option) {
            [$key, $value] = array_pad(explode('=', $option, 2), 2, '');
            $key = strtolower(rawurldecode($key));
            $value = strtolower(rawurldecode($value));
            if (in_array($key, ['tls', 'ssl'], true)) {
                if (isset($seen['tls']) || ! in_array($value, ['true', '1'], true)) {
                    return false;
                }
                $seen['tls'] = true;
                $tls = true;
            }
            if (in_array($key, ['tlsinsecure', 'tlsallowinvalidcertificates', 'tlsallowinvalidhostnames'], true)
                && ! in_array($value, ['false', '0'], true)) {
                return false;
            }
        }

        return $tls;
    }

    public static function assertPrimary(Database $database): void
    {
        $server = $database->getManager()->selectServer(new ReadPreference(ReadPreference::PRIMARY));
        if (! self::hosted()) {
            if (! in_array($server->getHost(), ['127.0.0.1', 'localhost'], true)) {
                throw new SecurityStateUnavailable('Local synthetic primary required.');
            }

            return;
        }
        if (! self::allowed()) {
            throw new SecurityStateUnavailable('Hosted synthetic configuration unavailable.');
        }
        $hello = iterator_to_array($database->command(['hello' => 1]), false)[0];
        if (($hello['isWritablePrimary'] ?? false) !== true || ! is_string($hello['setName'] ?? null)
            || $hello['setName'] === '' || ! isset($hello['logicalSessionTimeoutMinutes'])) {
            throw new SecurityStateUnavailable('Transaction-capable hosted primary required.');
        }
    }
}
