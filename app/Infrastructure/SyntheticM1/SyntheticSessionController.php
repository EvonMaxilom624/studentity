<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Authentication\SelfUserProfile;
use App\Infrastructure\Security\MongoAuthorizationRepository;
use App\Infrastructure\Security\SessionRevocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Int64;
use MongoDB\BSON\UTCDateTime;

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
        $transaction = $db->getManager()->startSession();
        try {
            $transaction->startTransaction();
            $db->selectCollection('user_sessions')->insertOne([
                '_id' => (string) Str::uuid(), 'user_id' => (string) $user->getAuthIdentifier(), 'session_digest' => new Binary(hex2bin($digest)),
                'security_epoch' => new Int64((int) $user->security_epoch), 'created_at' => new UTCDateTime,
                'expires_at' => new UTCDateTime((time() + 600) * 1000), 'schema_version' => 1,
            ], ['session' => $transaction]);
            app(SyntheticAuthenticationAudit::class)->record($db, true, (string) $user->getAuthIdentifier(), $transaction);
            $transaction->commitTransaction();
        } catch (\Throwable $error) {
            if ($transaction->isInTransaction()) {
                $transaction->abortTransaction();
            }
            throw $error;
        } finally {
            $transaction->endSession();
        }

        $context = app(MongoAuthorizationRepository::class)->context((string) $user->getAuthIdentifier(), $digest);
        app(SyntheticAuthority::class)->trust($context);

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
