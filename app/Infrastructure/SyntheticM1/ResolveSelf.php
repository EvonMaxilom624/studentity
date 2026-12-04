<?php

declare(strict_types=1);

namespace App\Infrastructure\SyntheticM1;

use App\Domain\Security\ResourceScope;
use Illuminate\Http\Request;

final class ResolveSelf
{
    public function handle(Request $request, \Closure $next): mixed
    {
        $id = (string) $request->user('sanctum')->getAuthIdentifier();
        $request->attributes->set('authorization.resource', new ResourceScope('account', $id, null, $id));

        return $next($request);
    }
}
