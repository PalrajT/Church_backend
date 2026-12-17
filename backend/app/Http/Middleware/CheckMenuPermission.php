<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckMenuPermission
{
    public function handle(Request $request, Closure $next, string $refKey, ?string $actionKey = null): Response
    {
        $user = $request->user();
        if (! $user) {
            return ApiResponse::send(401, null, 'Unauthenticated.');
        }

        if (! $user->hasMenuAccess($refKey, $actionKey)) {
            return ApiResponse::send(403, null, 'You do not have permission to perform this action.', true);
        }

        return $next($request);
    }
}
