<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\SelfUserProfile;
use App\Infrastructure\Security\SessionRevocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SyntheticSessionController
{
    public function login(Request $request)
    {
        abort_if(Auth::guard('web')->check(), 409);
        abort_if(array_diff(array_keys($request->all()), ['identifier', 'password', '_token']) !== [], 422);
        $input = $request->validate(['identifier' => 'required|string|max:254', 'password' => 'required|string|max:72']);
        $db = app('db')->connection('mongodb')->getDatabase();
        $key = 'synthetic-login:'.config('synthetic_m1.throttle_namespace', 'runtime').':'.hash('sha256', $request->ip());
        if (! (new SyntheticLoginLimiter($db))->attempt($key)) {
            abort(429, '', ['Retry-After' => '60']);
        }
        if (! Auth::guard('web')->attempt($input, false)) {
            app(SyntheticAuthenticationAudit::class)->record($db, false, null);
            abort(401);
        }
        $request->session()->regenerateToken();
        $user = Auth::guard('web')->user();
        $digest = hash('sha256', $request->session()->getId());
        try {
            (new SyntheticSessionIssuer($db))->issue((string) $user->getAuthIdentifier(), (int) $user->security_epoch, $digest);
        } catch (\Throwable $error) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $error;
        }

        return response()->json(['authenticated' => $user->kind === 'student', 'mfaPending' => $user->kind !== 'student']);
    }

    public function me(Request $request)
    {
        $user = $request->user('sanctum');
        $context = $request->attributes->get('authorization.context');
        $roles = array_values(array_unique(array_map(fn ($g) => $g->role->value, $context->grants)));

        return response()->json((new SelfUserProfile((string) $user->getAuthIdentifier(), $user->system_id, $context->accountState, $roles, $context->kind->value))->toOpenApi())->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        app(SessionRevocationService::class)->revoke($request);

        return response()->json(['accepted' => true])->header('Cache-Control', 'no-store');
    }
}
