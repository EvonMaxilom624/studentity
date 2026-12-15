<?php

namespace App\Infrastructure\Development;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EnsureDevelopmentAccount
{
    public function handle(Request $request, Closure $next)
    {
        // Forget any resolved identity: every operation reads current revocation state.
        $guard = Auth::guard('development');
        $guard->forgetUser();
        $user = $guard->user();
        if (! $user || ! $user->enabled || ! in_array($user->role, ['developer', 'reviewer'], true) || $request->session()->get('development.session_epoch') !== (int) ($user->session_epoch ?? 0)) {
            $guard->logout();

            return response()->json(['message' => 'Authentication required.'], 401);
        }

        return $next($request);
    }
}
