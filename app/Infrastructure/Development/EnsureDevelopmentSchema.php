<?php

namespace App\Infrastructure\Development;

use Closure;
use Illuminate\Http\Request;

final class EnsureDevelopmentSchema
{
    public function handle(Request $request, Closure $next)
    {
        if (config('development.enabled') === true) {
            try {
                DevelopmentSchema::assertReady(app('db')->connection('development')->getDatabase());
            } catch (\Throwable) {
                return response()->json(['message' => 'Development database is not ready.'], 503);
            }
        }

        return $next($request);
    }
}
