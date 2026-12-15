<?php

namespace App\Infrastructure\SyntheticDemo;

use App\Infrastructure\SyntheticM1\SyntheticRuntime;
use Illuminate\Http\Request;

final class RequireStudentDemo
{
    public function handle(Request $request, \Closure $next): mixed
    {
        abort_unless(config('synthetic_demo.enabled') === true && SyntheticRuntime::allowed(), 404);
        app(DemoSetup::class)->schema();

        return $next($request);
    }
}
