<?php

namespace App\Helpers;

use App\Models\System\RevokedToken;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Token
{
    protected static $key = null;

    protected static function getKey(): string
    {
        if (self::$key === null) {
            self::$key = config('app.jwt_key');
            if (empty(self::$key)) {
                throw new \RuntimeException('JWT key is not configured. Set jwt_key in config/app.php or .env');
            }
        }

        return self::$key;
    }

    /**
     * Hash a token for secure storage.
     */
    protected static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function encode(array $payload): string
    {
        $payload['iat'] = time();
        if (! isset($payload['expires_at'])) {
            $payload['expires_at'] = strtotime('+8 hours');
        }

        return JWT::encode($payload, self::getKey(), 'HS256');
    }

    public static function decode(string $token): ?object
    {
        try {
            $decoded = JWT::decode($token, new Key(self::getKey(), 'HS256'));

            return $decoded;
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function validate(string $token): bool
    {
        $cacheKey = 'revoked_token_'.self::hashToken($token);
        try {
            if (Cache::get($cacheKey)) {
                return false;
            }
        } catch (\Exception $e) {
            // Cache unavailable — check DB revocation directly and fail closed on DB failure
            Log::warning('Cache unavailable during token validation', ['error' => $e->getMessage()]);
            if (self::isRevoked($token)) {
                return false;
            }
        }

        $decoded = self::decode($token);
        if (! $decoded) {
            return false;
        }
        if (! isset($decoded->expires_at)) {
            return false;
        }
        if ($decoded->expires_at < time()) {
            return false;
        }

        return true;
    }

    public static function getUserFromToken(string $token): ?object
    {
        $decoded = self::decode($token);
        if (! $decoded || ! isset($decoded->user)) {
            return null;
        }

        return $decoded->user;
    }

    /**
     * Get the churches_id from the JWT token.
     */
    public static function getChurchIdFromToken(string $token): ?int
    {
        $decoded = self::decode($token);
        if (! $decoded || ! isset($decoded->churches_id)) {
            return null;
        }

        return (int) $decoded->churches_id;
    }

    public static function encodeContinuation(string $childUuid, int $ttlDays = 7): string
    {
        return self::encode([
            'purpose' => 'registration_continuation',
            'child_uuid' => $childUuid,
            'expires_at' => now()->addDays($ttlDays)->timestamp,
        ]);
    }

    public static function verifyContinuation(?string $token, ?string $expectedUuid = null): ?string
    {
        if (empty($token) || ! self::validate($token) || self::isRevoked($token)) {
            return null;
        }

        $decoded = self::decode($token);
        if (! $decoded || ($decoded->purpose ?? null) !== 'registration_continuation') {
            return null;
        }

        $tokenUuid = isset($decoded->child_uuid) ? (string) $decoded->child_uuid : '';
        if ($tokenUuid === '' || ($expectedUuid !== null && ! hash_equals($tokenUuid, $expectedUuid))) {
            return null;
        }

        return $tokenUuid;
    }

    public static function revoke(string $token): bool
    {
        try {
            $decoded = self::decode($token);
            if (! $decoded) {
                return false;
            }

            RevokedToken::create([
                'token_hash' => self::hashToken($token),
                'user_id' => $decoded->user->id ?? 0,
                'expires_at' => date('Y-m-d H:i:s', $decoded->expires_at ?? time()),
            ]);

            try {
                $cacheKey = 'revoked_token_'.self::hashToken($token);
                Cache::put($cacheKey, true, 8 * 3600);
            } catch (\Exception $e) {
                // Cache write failed — revocation is still persisted in DB
                Log::warning('Cache write failed during token revocation', ['error' => $e->getMessage()]);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to revoke token', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public static function isRevoked(string $token): bool
    {
        $tokenHash = self::hashToken($token);
        $cacheKey = 'revoked_token_'.$tokenHash;

        try {
            if (Cache::get($cacheKey)) {
                return true;
            }
        } catch (\Exception $e) {
            // Cache unavailable — fall through to DB check
            Log::warning('Cache unavailable during revocation check', ['error' => $e->getMessage()]);
        }

        try {
            $exists = RevokedToken::where('token_hash', $tokenHash)->exists();
        } catch (\Throwable $e) {
            // DB check failed — fail closed: reject token to prevent revoked tokens
            // from being accepted during database outages
            Log::error('DB check failed during revocation check', ['error' => $e->getMessage()]);

            return true;
        }

        if ($exists) {
            try {
                Cache::put($cacheKey, true, 8 * 3600);
            } catch (\Exception $e) {
                // Cache write failed — non-critical, revocation still works via DB
            }
        }

        return $exists;
    }
}
