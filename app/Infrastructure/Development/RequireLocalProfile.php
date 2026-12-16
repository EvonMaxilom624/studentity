<?php

namespace App\Infrastructure\Development;

use Illuminate\Http\Request;

final class RequireLocalProfile
{
    public function handle(Request $request, \Closure $next)
    {
        abort_unless(LocalProfileSchema::enabled() && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true), 404);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== rtrim(config('app.url'), '/'), 419);
        try {
            LocalProfileSchema::assertReady(LocalProfileSchema::database());
        } catch (\Throwable) {
            return response()->json(['message' => 'Local profile metadata is unavailable. Initialize and review it locally.'], 503);
        }

        return $next($request);
    }
}
