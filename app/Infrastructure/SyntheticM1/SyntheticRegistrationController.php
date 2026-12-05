<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;

final class SyntheticRegistrationController
{
    private function throttle(Request $request, string $kind): void
    {
        $key = $kind.':'.config('synthetic_m1.throttle_namespace', 'runtime').':'.hash('sha256', $request->ip());
        abort_unless((new SyntheticLoginLimiter(app('db')->connection('mongodb')->getDatabase()))->attempt($key), 429, '', ['Retry-After' => '60']);
    }

    public function start(Request $request, SyntheticRegistrationService $service)
    {
        $this->throttle($request, 'registration-start');

        return response()->json($service->start($request->except('_token')))->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, SyntheticRegistrationService $service)
    {
        $this->throttle($request, 'registration-verify');
        abort_if(array_diff(array_keys($request->all()), ['challengeId', 'oneTimeCode', '_token']) !== [], 422);
        $data = $request->validate(['challengeId' => 'required|uuid', 'oneTimeCode' => 'required|string|regex:/\\A[0-9]{4,12}\\z/D']);

        return response()->json($service->verify($data['challengeId'], $data['oneTimeCode']))->header('Cache-Control','no-store');
    }
}
