<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class SyntheticRecoveryController
{
    private function actor(Request $r): array
    {
        return [(string) $r->user('sanctum')->getAuthIdentifier(), hash('sha256', $r->session()->getId())];
    }

    private function execute(Request $request, callable $action): array
    {
        try {
            return $action();
        } catch (\Throwable $error) {
            app(SyntheticAuthenticationAudit::class)->record(app('db')->connection('mongodb')->getDatabase(), false,
                $request->user('sanctum')?->getAuthIdentifier());
            throw $error;
        }
    }

    private function closed(Request $r, array $keys): void
    {
        abort_if(array_diff(array_keys($r->all()), [...$keys, '_token']) !== [], 422);
    }

    public function request(Request $r, SyntheticRecoveryService $service)
    {
        $this->closed($r, ['reason', 'evidenceRefs']);
        $data = $r->validate(['reason' => 'required|string|max:500', 'evidenceRefs' => 'sometimes|array|max:6', 'evidenceRefs.*' => 'required|uuid|distinct']);
        [$user,$digest] = $this->actor($r);
        abort_unless((new SyntheticLoginLimiter(app('db')->connection('mongodb')->getDatabase()))->attempt('iam06:'.config('synthetic_m1.throttle_namespace', 'runtime').':request:'.$user), 429);

        return response()->json($this->execute($r, fn () => $service->request($user, $digest, $data)))->header('Cache-Control', 'no-store');
    }

    public function decide(Request $r, string $caseId, SyntheticRecoveryService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $this->closed($r, ['decision', 'reason', 'evidenceRef']);
        $data = $r->validate(['decision' => 'required|in:approve,deny', 'reason' => 'required|string|max:500', 'evidenceRef' => 'sometimes|uuid']);
        [$user,$digest] = $this->actor($r);

        return response()->json($this->execute($r, fn () => $service->decide($user, $digest, $caseId, $data)))->header('Cache-Control', 'no-store');
    }

    public function startEmail(Request $r, string $caseId, SyntheticRecoveryService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $this->closed($r, ['email']);
        $data = $r->validate(['email' => 'required|string|email:rfc|max:254']);
        [$user,$digest] = $this->actor($r);

        return response()->json($this->execute($r, fn () => $service->startEmail($user, $digest, $caseId, $data['email'])), 202)->header('Cache-Control', 'no-store');
    }

    public function confirmEmail(Request $r, string $caseId, SyntheticRecoveryService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $this->closed($r, ['oneTimeCode']);
        $data = $r->validate(['oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D']]);
        [$user,$digest] = $this->actor($r);

        return response()->json($this->execute($r, fn () => $service->confirmEmail($user, $digest, $caseId, $data['oneTimeCode'])))->header('Cache-Control', 'no-store');
    }

    public function complete(Request $r, SyntheticRecoveryService $service)
    {
        $this->closed($r, ['caseId', 'token', 'newPassword']);
        $data = $r->validate(['caseId' => 'required|uuid', 'token' => 'required|string|size:64', 'newPassword' => 'required|string|min:10|max:72']);
        abort_unless((new SyntheticLoginLimiter(app('db')->connection('mongodb')->getDatabase()))->attempt('iam06:'.config('synthetic_m1.throttle_namespace', 'runtime').':complete:'.hash('sha256', $r->ip())), 429);
        $result = $this->execute($r, fn () => $service->complete($data['caseId'], $data['token'], $data['newPassword']));
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
