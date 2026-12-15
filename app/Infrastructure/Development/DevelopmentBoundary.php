<?php

namespace App\Infrastructure\Development;

use Closure;
use Illuminate\Http\Request;

final class DevelopmentBoundary
{
    public function handle(Request $request, Closure $next)
    {
        if (config('development.enabled') !== true) {
            return $next($request);
        }
        if (! $request->is('/', 'up', 'm0/health', 'sanctum/csrf-cookie', 'api/v1/development/*')) {
            abort(404);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
