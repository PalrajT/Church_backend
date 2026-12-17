<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * Role hierarchy:
     * - super_user: full system access, no church filter
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $roleName = str_replace(' ', '_', strtolower(trim($user?->role?->name ?? '')));

        $allowedRoles = [
            'super_user',
            'administrator',
            'admin',
        ];

        if (! $user || ! $user->role || ! in_array($roleName, $allowedRoles)) {
            return ApiResponse::send(403, null, 'Unauthorized. Admin access required.');
        }

        $request->attributes->set('role_level', $roleName);

        return $next($request);
    }
}
