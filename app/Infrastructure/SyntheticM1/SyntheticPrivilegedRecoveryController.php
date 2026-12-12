<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class SyntheticPrivilegedRecoveryController
{
    private function run(Request $r, callable $action): mixed
    {
        $db = app('db')->connection('mongodb')->getDatabase();
        abort_unless((new SyntheticLoginLimiter($db))->attempt('iam07:'.config('synthetic_m1.throttle_namespace', 'runtime').':'.$r->path().':'.hash('sha256', $r->ip())), 429);
        try {
            return response()->json($action())->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            app(SyntheticAuthenticationAudit::class)->record($db, false, null);
            throw $e;
        }
    }

    private function closed(Request $r, array $fields): void
    {
        abort_if(array_diff(array_keys($r->all()), [...$fields, '_token']) !== [], 422);
    }

    public function approve(Request $r, string $caseId, SyntheticPrivilegedRecoveryService $service)
    {
        abort_unless(Str::isUuid($caseId), 422);
        $this->closed($r, ['custodianAppointmentRef', 'decision', 'evidenceRef']);
        $data = $r->validate(['custodianAppointmentRef' => 'required|uuid', 'decision' => 'required|in:approve,deny', 'evidenceRef' => 'required|uuid']);

        return $this->run($r, fn () => $service->approve($caseId, $data, (string) $r->header('X-Studentity-Custodian-Proof', '')));
    }

    public function begin(Request $r, SyntheticPrivilegedRecoveryService $service)
    {
        $this->closed($r, ['caseId', 'token', 'newPassword']);
        $data = $r->validate(['caseId' => 'required|uuid', 'token' => 'required|string|size:64', 'newPassword' => 'required|string|min:10|max:72']);

        return $this->run($r, fn () => $service->begin($data['caseId'], $data['token'], $data['newPassword']));
    }

    public function complete(Request $r, SyntheticPrivilegedRecoveryService $service)
    {
        $this->closed($r, ['caseId', 'token', 'oneTimeCode']);
        $data = $r->validate(['caseId' => 'required|uuid', 'token' => 'required|string|size:64', 'oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D']]);
        $response = $this->run($r, fn () => $service->complete($data['caseId'], $data['token'], $data['oneTimeCode']));
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return $response;
    }
}
