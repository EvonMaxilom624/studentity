<?php

namespace App\Infrastructure\SyntheticDemo;

use Illuminate\Http\Request;

final class RequireStudentDemo
{
    public function handle(Request $request, \Closure $next): mixed
    {
        // Allow local/testing environments OR production with hosted demo database configured.
        $isLocalEnvironment = app()->environment('local', 'testing');
        $isHostedDemo = app()->environment('production') && env('STUDENTITY_DEMO_HOSTED_MONGODB', false) === true;
        abort_unless(config('synthetic_demo.enabled') === true && ($isLocalEnvironment || $isHostedDemo), 404);
        app(DemoSetup::class)->schema();

        return $next($request);
    }
}
