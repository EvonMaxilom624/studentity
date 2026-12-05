<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

final class SyntheticStaffController
{
    private function closed(Request $request, array $fields): void
    {
        abort_if(array_diff(array_keys($request->all()), array_merge($fields, ['_token'])) !== [], 422);
    }

    private function principal(Request $request): array
    {
        return [(string) $request->user('sanctum')->getAuthIdentifier(), hash('sha256', $request->session()->getId())];
    }

    private function execute(Request $request, callable $action)
    {
        $rotated = false;
        $rotate = function () use ($request, &$rotated): string {
            $request->session()->migrate(true);
            $request->session()->regenerateToken();
            $rotated = true;

            return hash('sha256', $request->session()->getId());
        };
        try {
            return response()->json($action($rotate))->header('Cache-Control', 'no-store');
        } catch (\Throwable $error) {
            if ($rotated) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            app(SyntheticAuthenticationAudit::class)->record(app('db')->connection('mongodb')->getDatabase(), false, $request->user('sanctum')?->getAuthIdentifier());
            throw $error;
        }
    }

    public function startEnrollment(Request $request, SyntheticMfaService $service)
    {
        $this->closed($request, ['password']);
        $data = $request->validate(['password' => 'required|string|max:72']);
        abort_if(strlen($data['password']) > 72 || str_contains($data['password'], chr(0)), 422);
        [$user,$digest] = $this->principal($request);

        return $this->execute($request, fn () => $service->start($user, $digest, $data['password']));
    }

    public function confirmEnrollment(Request $request, string $enrollmentId, SyntheticMfaService $service)
    {
        $this->closed($request, ['oneTimeCode']);
        abort_unless(Str::isUuid($enrollmentId), 422);
        $data = $request->validate(['oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D']]);
        [$user,$digest] = $this->principal($request);

        return $this->execute($request, fn ($rotate) => $service->confirm($user, $digest, $enrollmentId, $data['oneTimeCode'], $rotate));
    }

    public function verify(Request $request, SyntheticMfaService $service)
    {
        $this->closed($request, ['oneTimeCode', 'challengeId']);
        $data = $request->validate(['oneTimeCode' => ['required', 'string', 'regex:/\A[0-9]{6}\z/D'], 'challengeId' => 'sometimes|required|uuid']);
        [$user,$digest] = $this->principal($request);

        return $this->execute($request, fn ($rotate) => $service->verify($user, $digest, $data['oneTimeCode'], $rotate, $data['challengeId'] ?? null));
    }

    public function invite(Request $request, SyntheticCoordinatorService $service)
    {
        $this->closed($request, ['email', 'programId', 'permissionKeys']);
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254', 'programId' => 'required|uuid', 'permissionKeys' => 'sometimes|array|min:1|max:3', 'permissionKeys.*' => 'required|string|distinct']);
        abort_unless(str_ends_with(strtolower($data['email']), '@example.invalid'), 422);
        [$user,$digest] = $this->principal($request);

        return $this->execute($request, fn () => $service->invite($user, $digest, $data));
    }

    public function accept(Request $request, SyntheticCoordinatorService $service)
    {
        $this->closed($request, ['token', 'newPassword']);
        $data = $request->validate(['token' => 'required|string|max:101', 'newPassword' => 'required|string|min:10|max:72']);
        abort_if(strlen($data['newPassword']) > 72 || str_contains($data['newPassword'], chr(0)), 422);
        abort_if(Auth::guard('web')->check(), 409);

        return $this->execute($request, fn () => $service->accept($data['token'], $data['newPassword']));
    }

    public function revoke(Request $request, string $grantId, SyntheticCoordinatorService $service)
    {
        $this->closed($request, ['decision', 'reason', 'evidenceRef']);
        abort_unless(Str::isUuid($grantId), 422);
        $data = $request->validate(['decision' => 'required|in:revoke', 'reason' => 'required|string|max:500', 'evidenceRef' => 'sometimes|required|string|max:200']);
        [$user,$digest] = $this->principal($request);

        return $this->execute($request, fn () => $service->revoke($user, $digest, $grantId, $data));
    }
}
