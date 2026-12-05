<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Models\AuthenticatedUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SyntheticAuthChallengeController
{
    private function throttle(Request $request, string $operation, ?string $email = null): void
    {
        $db = app('db')->connection('mongodb')->getDatabase();
        $prefix = 'iam03:'.config('synthetic_m1.throttle_namespace', 'runtime').':'.$operation.':';
        abort_unless((new SyntheticLoginLimiter($db))->attempt($prefix.hash('sha256', $request->ip())), 429, '', ['Retry-After' => '60']);
        if ($email !== null) {
            $key = $prefix.'recipient:'.app(SyntheticAuthCrypto::class)->recipient(strtolower(trim($email)));
            abort_unless((new SyntheticLoginLimiter($db))->attempt($key, 1, 30), 429, '', ['Retry-After' => '30']);
        }
    }

    private function email(Request $request): string
    {
        abort_if(array_diff(array_keys($request->all()), ['email', '_token']) !== [], 422);
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254']);
        abort_unless(str_ends_with(strtolower($data['email']), '@example.invalid'), 422);

        return $data['email'];
    }

    public function startLogin(Request $request, SyntheticAuthChallengeService $service)
    {
        $email = $this->email($request);
        $this->throttle($request, 'login-start', $email);

        return response()->json($service->start($email, 'login'), 202)->header('Cache-Control', 'no-store');
    }

    public function startReset(Request $request, SyntheticAuthChallengeService $service)
    {
        $email = $this->email($request);
        $this->throttle($request, 'reset-start', $email);

        return response()->json($service->start($email, 'reset'), 202)->header('Cache-Control', 'no-store');
    }

    public function login(Request $request, SyntheticAuthChallengeService $service)
    {
        abort_if(Auth::guard('web')->check(), 409);
        abort_if(array_diff(array_keys($request->all()), ['challengeId', 'oneTimeCode', '_token']) !== [], 422);
        $data = $request->validate(['challengeId' => 'required|uuid', 'oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{4,12}\z/D']]);
        $this->throttle($request, 'login-verify');
        try {
            $result = $service->login($data['challengeId'], $data['oneTimeCode'], function (string $id) use ($request): string {
                $user = AuthenticatedUser::find($id);
                abort_if($user === null, 401);
                Auth::guard('web')->login($user, false);
                $request->session()->regenerateToken();

                return hash('sha256', $request->session()->getId());
            });
        } catch (\Throwable $error) {
            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            throw $error;
        }

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function reset(Request $request, SyntheticAuthChallengeService $service)
    {
        abort_if(array_diff(array_keys($request->all()), ['token', 'newPassword', '_token']) !== [], 422);
        $data = $request->validate(['token' => 'required|string|max:101', 'newPassword' => 'required|string|min:10|max:72']);
        abort_if(strlen($data['newPassword']) > 72 || str_contains($data['newPassword'], chr(0)), 422);
        $this->throttle($request, 'reset-complete');
        $result = $service->reset($data['token'], $data['newPassword']);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
