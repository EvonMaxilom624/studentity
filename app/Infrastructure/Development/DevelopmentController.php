<?php

namespace App\Infrastructure\Development;

use App\Models\DevelopmentAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use MongoDB\Operation\FindOneAndUpdate;

final class DevelopmentController
{
    public function login(Request $request)
    {
        if (array_diff(array_keys($request->all()), ['email', 'password', '_token'])) {
            throw ValidationException::withMessages(['request' => 'Unsupported login field.']);
        }
        $data = $request->validate(['email' => 'required|string|email|max:254', 'password' => 'required|string|max:72']);
        $key = config('development.throttle_namespace').':'.hash('sha256', $request->ip());
        $expired = ['$lte' => [['$ifNull' => ['$expires', '$$NOW']], '$$NOW']];
        $row = app('db')->connection('development')->getDatabase()->selectCollection('development_login_limits')->findOneAndUpdate(['_id' => $key], [['$set' => [
            'attempts' => ['$cond' => [$expired, 1, ['$min' => [6, ['$add' => [['$ifNull' => ['$attempts', 0]], 1]]]]]],
            'expires' => ['$cond' => [$expired, ['$dateAdd' => ['startDate' => '$$NOW', 'unit' => 'second', 'amount' => 60]], '$expires']],
        ]]], ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        if ($row['attempts'] > 5) {
            return response()->json(['message' => 'Too many login attempts. Try again shortly.'], 429, ['Retry-After' => '60']);
        }
        if (! Auth::guard('development')->attempt(['email' => strtolower(trim($data['email'])), 'password' => $data['password'], 'enabled' => true], false)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }
        $request->session()->put('development.session_epoch', (int) (Auth::guard('development')->user()->session_epoch ?? 0));
        $request->session()->regenerateToken();

        return $this->me();
    }

    public function me()
    {
        $user = Auth::guard('development')->user();

        return response()->json(['user' => ['id' => (string) $user->getAuthIdentifier(), 'email' => $user->email, 'role' => $user->role]]);
    }

    public function identity()
    {
        $user = Auth::guard('development')->user();

        return response()->json(['identity' => [
            'accountId' => (string) $user->getAuthIdentifier(), 'email' => $user->email,
            'accountRole' => $user->role, 'accountStatus' => 'active',
            'emailVerification' => 'not_recorded', 'academicVerification' => 'not_verified',
            'systemId' => null, 'publicRegistration' => 'unavailable',
        ]]);
    }

    public function status()
    {
        DevelopmentSchema::assertReady(app('db')->connection('development')->getDatabase());

        return response()->json(['database' => ['connected' => true, 'studentRecords' => 0],
            'localProfilesAvailable' => LocalProfileSchema::enabled(),
            'access' => 'restricted-development', 'institutionalWorkflows' => 'pending-integration']);
    }

    public function logout(Request $request)
    {
        // Revokes every development session, including stale writes from in-flight requests.
        DevelopmentAccount::where('_id', Auth::guard('development')->id())->increment('session_epoch');
        Auth::guard('development')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }
}
