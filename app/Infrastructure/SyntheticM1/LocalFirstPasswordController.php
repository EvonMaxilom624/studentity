<?php

namespace App\Infrastructure\SyntheticM1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

final class LocalFirstPasswordController
{
    public function __invoke(Request $request, LocalRoleAccountService $service)
    {
        abort_if(Auth::guard('web')->check(), 409);
        abort_if(array_diff(array_keys($request->all()), ['alias', 'temporaryPassword', 'password', 'password_confirmation', '_token']), 422);
        $validator = Validator::make($request->all(), ['alias' => 'required|string|max:254', 'temporaryPassword' => 'required|string|min:16|max:72',
            'password' => 'required|string|min:16|max:72|confirmed']);
        // Reject without Laravel redirect validation: never flash the temporary secret.
        abort_if($validator->fails(), 422);
        $data = $validator->validated();
        $db = app('db')->connection('mongodb')->getDatabase();
        $key = 'local-first-password:'.LocalRoleAccounts::scope().':'.hash('sha256', $request->ip());
        abort_unless((new SyntheticLoginLimiter($db))->attempt($key), 429, '', ['Retry-After' => '60']);
        try {
            $result = $service->finish($data['alias'], $data['temporaryPassword'], $data['password']);
        } catch (\Throwable $error) {
            app(SyntheticAuthenticationAudit::class)->record($db, false, null);
            throw $error;
        }

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
