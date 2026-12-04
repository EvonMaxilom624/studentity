<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;

final class RequireSyntheticRuntime
{
    public function handle(Request $request, \Closure $next): mixed
    {
        self::admit($request);
        abort_unless(config('synthetic_m1.enabled') === true && app()->environment('local', 'testing')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true), 404);

        SyntheticSecuritySchema::check(app('db')->connection('mongodb')->getDatabase());

        return $next($request);
    }

    public static function admit(Request $request): void
    {
        abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true), 404);
        $origin = $request->headers->get('Origin');
        if ($origin !== null) {
            abort_unless(hash_equals(rtrim(config('app.url'), '/'), $origin), 419);
        }
    }
}
