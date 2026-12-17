<?php

namespace App\Http\Middleware;

use App\Helpers\ApiResponse;
use App\Helpers\Token;
use App\Models\User\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApi
{
    public function handle(Request $request, Closure $next): Response
    {
        // Reject raw browser-cookie auth on GET/HEAD (e.g. direct PDF/download links) to prevent CSRF;
        // legitimate clients and the Next.js BFF pass Authorization: Bearer tokens.
        $token = in_array($request->method(), ['GET', 'HEAD'], true)
            ? $request->bearerToken()
            : ($request->bearerToken()
                ?? $request->cookie('church_admin_session')
                ?? $request->cookie('token'));

        if (! $token) {
            return ApiResponse::send(401, null, 'Authorization token required.');
        }

        if (! Token::validate($token)) {
            return ApiResponse::send(401, null, 'Invalid or expired token.');
        }

        if (Token::isRevoked($token)) {
            return ApiResponse::send(401, null, 'Token has been revoked.');
        }

        $userData = Token::getUserFromToken($token);
        if (! $userData || ! isset($userData->id)) {
            return ApiResponse::send(401, null, 'Invalid token payload.');
        }

        $user = User::with(['role', 'type'])->find($userData->id);
        if (! $user) {
            return ApiResponse::send(401, null, 'User not found.');
        }

        if ($user->status !== 'active') {
            return ApiResponse::send(403, null, 'Your account is not active.');
        }

        $decoded = Token::decode($token);
        $passwordChangedAt = $user->getAttribute('password_changed_at');
        if ($passwordChangedAt && (int) ($decoded->iat ?? 0) < $user->password_changed_at->timestamp) {
            return ApiResponse::send(401, null, 'Token has been revoked.');
        }

        // Resolve churches_id from token
        $churchId = Token::getChurchIdFromToken($token);

        // Validate user has access to this church (F-005)
        if ($churchId && ! $user->isSuperUser() && $user->churches_id) {
            $accessibleChurchIds = $user->accessibleChurches()->pluck('id')->toArray();
            if (! in_array($churchId, $accessibleChurchIds)) {
                return ApiResponse::send(401, null, 'Tenant context mismatch: you do not have access to this church.');
            }
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('user', $user);
        $request->attributes->set('user_id', $user->id);
        $request->merge(['user' => $user]);

        // Set verified tenant churches_id on request attributes for BelongsToChurch scoping
        if ($churchId) {
            $request->attributes->set('churches_id', (int) $churchId);
            $request->attributes->set('jwt_church_id', (int) $churchId);
        } elseif ($user->churches_id) {
            $request->attributes->set('churches_id', (int) $user->churches_id);
        }

        return $next($request);
    }
}
