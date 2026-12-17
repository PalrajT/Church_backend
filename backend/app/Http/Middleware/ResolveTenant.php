<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use App\Models\System\Church;
use App\Helpers\ChurchDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * Resolve the current church (tenant) from the request.
     * Must run after AuthenticateApi.
     *
     * Priority:
     * 1. churches_id in JWT token (set by AuthenticateApi)
     * 2. User's default churches_id
     *
     * NOTE: Header-based church switching (X-Church-ID) has been removed
     * for security. Church switching must go through the /admin/switch-church
     * endpoint which re-mints the JWT with the new churches_id.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponse::send(401, null, 'Authentication required.');
        }

        $churchId = null;

        // 1. Already resolved by AuthenticateApi from JWT
        $churchId = $request->attributes->get('churches_id');

        // 2. User's default church
        if (! $churchId && $user->churches_id) {
            $churchId = $user->churches_id;
        }

        // Validate access
        if ($churchId && ! $user->isSuperUser() && $user->churches_id) {
            $accessibleChurchIds = $user->accessibleChurches()->pluck('id')->toArray();
            if (! in_array($churchId, $accessibleChurchIds)) {
                return ApiResponse::send(403, null, 'You do not have access to this church.');
            }
        }

        // Set resolved churches_id
        if ($churchId) {
            $request->attributes->set('churches_id', $churchId);

            $church = Church::findConfig($churchId);
            if ($church) {
                $request->attributes->set('current_church', $church);

                // Switch to tenant databases if configured and running on MySQL
                if (config('database.default') === 'mysql' && ($church->db_name || $church->db_external_name)) {
                    try {
                        $dbManager = new ChurchDatabaseManager($church);
                        if ($church->db_name) {
                            $dbManager->switchToTenant();
                            $request->attributes->set('use_tenant_db', true);
                        }
                        if ($church->db_external_name) {
                            $dbManager->switchToExternalTenant();
                            $request->attributes->set('use_external_tenant_db', true);
                        }
                    } catch (\Exception $e) {
                        Log::error(
                            "Failed to switch to tenant database for church: {$church->name}",
                            ['churches_id' => $church->id, 'error' => $e->getMessage()]
                        );

                        return ApiResponse::send(500, null, 'Unable to connect to church database. Please try again later.');
                    }
                }
            }
        }

        return $next($request);
    }
}
