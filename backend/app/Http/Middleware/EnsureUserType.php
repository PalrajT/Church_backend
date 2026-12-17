<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserType
{
    /**
     * ponytail: Enforce user category archetypes (Administrator, Consultant, Secretary, Agent)
     * Super users bypass type restrictions. Agents (type 6) are blocked from Tray and Settings.
     */
    public function handle(Request $request, Closure $next, ...$allowedTypes): Response
    {
        $user = $request->user();
        if (! $user) {
            return ApiResponse::send(401, null, 'Unauthenticated.');
        }

        if ($user->isAdminOrSuperUser()) {
            return $next($request);
        }

        $typeName = strtolower(trim($user->type?->name ?? ''));
        $allowed = array_map(fn ($t) => strtolower(trim($t)), $allowedTypes);

        if (! empty($allowed) && ! in_array($typeName, $allowed)) {
            return ApiResponse::send(403, null, 'Access denied for user type: '.($user->type?->name ?? 'Unknown'));
        }

        return $next($request);
    }
}
