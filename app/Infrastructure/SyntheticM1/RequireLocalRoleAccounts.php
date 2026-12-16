<?php

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;

final class RequireLocalRoleAccounts
{
    public function handle(Request $request, \Closure $next)
    {
        abort_unless(LocalRoleAccounts::enabled(), 404);
        RequireSyntheticRuntime::admit($request);
        LocalRoleAccounts::schema(app('db')->connection('mongodb')->getDatabase());

        return $next($request);
    }
}
