<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ApiResponse;
use App\Helpers\Common;
use App\Helpers\Token;
use App\Http\Controllers\Controller;
use App\Models\System\Church;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'username' => ['required', 'string'],
                'password' => ['required', 'string'],
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $user = User::with(['role', 'type'])
                ->where('username', $request->username)
                ->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                return ApiResponse::send(401, null, 'The provided credentials are incorrect.', true);
            }

            if ($user->status !== 'active') {
                return ApiResponse::send(403, null, 'Your account is not active.', true);
            }

            // Reject if assigned church is inactive
            if ($user->church && $user->church->status !== 'active') {
                return ApiResponse::send(403, null, 'The assigned church is not active.', true);
            }

            // Get accessible churches
            $churches = $user->accessibleChurches()->toArray();
            $accessibleIds = array_column($churches, 'id');

            // Optional requested church by slug/alias (e.g., church / practice_name)
            $requestedChurchTerm = $request->input('church') ?? $request->input('practice_name');
            $requestedChurch = $requestedChurchTerm ? Church::findBySlugOrAlias((string) $requestedChurchTerm) : null;

            if ($requestedChurch && ($user->isSuperUser() || in_array((int) $requestedChurch->id, $accessibleIds, true))) {
                $defaultChurchId = (int) $requestedChurch->id;
            } elseif ($user->churches_id) {
                $defaultChurchId = (int) $user->churches_id;
            } else {
                $configuredDefault = config('churches.default_id');
                $defaultChurchId = ($configuredDefault && in_array((int) $configuredDefault, $accessibleIds, true))
                    ? (int) $configuredDefault
                    : ($churches[0]['id'] ?? null);
            }

            // Encode JWT with churches_id and user type claims
            $token = Token::encode([
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'role_id' => $user->role_id,
                    'role_name' => $user->role?->name ?? ($user->username === 'admin' ? 'Super User' : null),
                    'type_id' => $user->type_id,
                    'type_name' => $user->type?->name,
                ],
                'churches_id' => $defaultChurchId,
                'expires_at' => strtotime('+8 hours'),
            ]);

            return ApiResponse::send(200, [
                'token' => $token,
                'user' => $user,
                'churches' => $churches,
                'current_church_id' => $defaultChurchId,
                'super_user_role' => $user->hasAllMenuAccess(),
                'permissions' => $user->getAllowedMenus(),
            ], 'Login successful.')->cookie(
                'church_admin_session',
                $token,
                480,
                '/',
                null,
                config('session.secure', false),
                true,
                false,
                'lax'
            );
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function me(Request $request)
    {
        $response = null;
        try {
            $user = $request->user();
            if ($user) {
                $user->load(['role', 'type']);

                $response = [
                    'user' => $user,
                    'churches' => $user->accessibleChurches()->toArray(),
                    'current_church_id' => $request->attributes->get('churches_id'),
                    'super_user_role' => $user->hasAllMenuAccess(),
                    'permissions' => $user->getAllowedMenus(),
                ];

                return ApiResponse::send(200, $response, 'User retrieved successfully.');
            }

            return ApiResponse::send(404, null, 'User not found.');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function refresh(Request $request)
    {
        $response = null;
        try {
            $user = $request->user();
            $churchId = $request->attributes->get('churches_id');

            $token = Token::encode([
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'role_id' => $user->role_id,
                    'role_name' => $user->role?->name ?? ($user->username === 'admin' ? 'Super User' : null),
                    'type_id' => $user->type_id,
                    'type_name' => $user->type?->name,
                ],
                'churches_id' => $churchId,
                'expires_at' => strtotime('+8 hours'),
            ]);

            $response = ['token' => $token];

            return ApiResponse::send(200, $response, 'Token refreshed successfully.')->cookie(
                'church_admin_session',
                $token,
                480,
                '/',
                null,
                config('session.secure', false),
                true,
                false,
                'lax'
            );
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    /**
     * Switch the active church for the current user.
     * Returns a new JWT with the updated churches_id.
     */
    public function switchChurch(Request $request)
    {
        try {
            $user = $request->user();
            $churchId = $request->input('churches_id') ?? $request->input('church_id');

            if (! $churchId) {
                return ApiResponse::send(422, null, 'churches_id is required.');
            }

            // Validate user has access to this church
            $accessibleChurchIds = $user->accessibleChurches()->pluck('id')->toArray();
            if (! in_array((int) $churchId, $accessibleChurchIds)) {
                return ApiResponse::send(403, null, 'You do not have access to this church.');
            }

            // Generate new token with updated churches_id and user type claims
            $token = Token::encode([
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'role_id' => $user->role_id,
                    'role_name' => $user->role?->name ?? ($user->username === 'admin' ? 'Super User' : null),
                    'type_id' => $user->type_id,
                    'type_name' => $user->type?->name,
                ],
                'churches_id' => (int) $churchId,
                'expires_at' => strtotime('+8 hours'),
            ]);

            $church = Church::findConfig($churchId);

            return ApiResponse::send(200, [
                'token' => $token,
                'current_church_id' => (int) $churchId,
                'church' => $church,
            ], 'Church switched successfully.')->cookie(
                'church_admin_session',
                $token,
                480,
                '/',
                null,
                config('session.secure', false),
                true,
                false,
                'lax'
            );
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function logout(Request $request)
    {
        $response = null;
        try {
            $token = $request->bearerToken()
                ?? $request->cookie('church_admin_session')
                ?? $request->cookie('token');

            if ($token) {
                $revoked = Token::revoke($token);
                if (! $revoked) {
                    Log::warning('Token revocation failed during logout', [
                        'user_id' => $request->user()?->id,
                    ]);
                }
            }

            $response = ['message' => 'Logged out successfully.'];

            return ApiResponse::send(200, $response, 'Logged out successfully.')
                ->withoutCookie('church_admin_session')
                ->withoutCookie('token');
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }

    public function changeOwnPassword(Request $request)
    {
        try {
            $validator = Common::validator($request, [
                'current_password' => ['required', 'string'],
                'new_password' => ['required', 'string', 'min:8', 'regex:/[A-Z]/', 'regex:/[a-z]/', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'],
            ], [
                'new_password.regex' => 'Password must contain uppercase, lowercase, a number, and a special character.',
            ]);

            if ($validator && $validator->fails()) {
                return ApiResponse::send(203, null, $validator->errors()->first(), true);
            }

            $user = $request->user();

            if (! Hash::check($request->current_password, $user->password)) {
                return ApiResponse::send(203, null, 'Current password is incorrect.', true);
            }

            $user->rotatePassword($request->new_password);

            // Revoke active token (header or cookie) so user must re-authenticate with new password
            $token = $request->bearerToken()
                ?? $request->cookie('church_admin_session')
                ?? $request->cookie('token');
            if ($token) {
                Token::revoke($token);
            }

            return ApiResponse::send(200, null, 'Password changed successfully. Please log in again.')
                ->withoutCookie('church_admin_session')
                ->withoutCookie('token');
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => __($e->getMessage()),
                'errors' => $e->errors(),
            ], $e->status);
        } catch (\Exception $e) {
            Log::error($e);

            return ApiResponse::send(500);
        }
    }
}
