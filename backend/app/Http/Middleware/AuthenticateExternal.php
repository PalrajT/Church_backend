<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use App\Helpers\ChurchDatabaseManager;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Models\Child\Child;
use App\Models\System\Church;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuthenticateExternal
{
    /**
     * Handle an incoming request.
     *
     * Validates JWT token from external form frontend, decrypts external_key,
     * merges external details into request, and switches to external DB.
     * Also checks email verification status for form submission.
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->header('Authorization')) {
            return ApiResponse::send(401, null, 'Unauthorized');
        }

        $token = explode(' ', $request->header('Authorization'));
        $token = isset($token[1]) ? $token[1] : '';

        if (! $token) {
            return ApiResponse::send(401, null, 'Unauthorized');
        }

        try {
            $decoded = Token::decode($token);

            if (! $decoded) {
                return ApiResponse::send(401, null, 'Invalid token');
            }

            $decoded = (array) $decoded;

            // Check expiry (require explicit expires_at claim)
            if (empty($decoded['expires_at']) || $decoded['expires_at'] < time()) {
                return ApiResponse::send(401, null, 'Link expired. Please get a new token.');
            }

            if (Token::isRevoked($token)) {
                return ApiResponse::send(401, null, 'Auth token is not valid');
            }

            // Decrypt external_key to get child_id, external_form_id, expires_at
            $externalKey = Common::decrypt($decoded['external_key'] ?? '');
            if (! $externalKey) {
                return ApiResponse::send(401, null, 'Invalid token.');
            }

            $externalDetails = json_decode($externalKey, true);
            if (! $externalDetails) {
                return ApiResponse::send(401, null, 'Invalid token data.');
            }

            // Check email verification for form submission (store endpoint)
            // Allow formData endpoint (read) without verification for email verification page
            $emailVerified = $decoded['email_verified'] ?? false;
            $isStoreEndpoint = $request->is('*/external/form/store');

            if ($isStoreEndpoint && ! $emailVerified) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'message' => __('Email verification required before submitting form.'),
                    'email_verified_required' => true,
                ], 403);
            }

            // Merge external details into request
            $request->merge(['external_details' => $externalDetails]);

            // Resolve church and switch tenant/external DBs when running on MySQL
            $churchId = $externalDetails['churches_id']
                ?? $decoded['churches_id']
                ?? (! empty($externalDetails['child_id']) ? Child::withoutChurchScope()->where('id', $externalDetails['child_id'])->value('churches_id') : null);

            if ($churchId) {
                $request->attributes->set('churches_id', (int) $churchId);
                $church = Church::findConfig($churchId);
                if ($church) {
                    $request->attributes->set('current_church', $church);
                    if (config('database.default') === 'mysql') {
                        $dbManager = new ChurchDatabaseManager($church);
                        if ($church->db_name) {
                            $dbManager->switchToTenant();
                            $request->attributes->set('use_tenant_db', true);
                        }
                        if ($church->db_external_name) {
                            $dbManager->switchToExternalTenant();
                            $request->attributes->set('use_external_tenant_db', true);
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error('AuthenticateExternal failed', ['error' => $e->getMessage()]);

            return ApiResponse::send(401, null, 'Token invalid');
        }

        return $next($request);
    }
}
