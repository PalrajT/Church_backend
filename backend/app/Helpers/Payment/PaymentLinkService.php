<?php

namespace App\Helpers\Payment;

use App\Models\Child\Child;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;

class PaymentLinkService
{
    protected int $expiryHours = 24;

    public function generateToken(int $childId, int $churchId): string
    {
        $payload = [
            'child_id' => $childId,
            'churches_id' => $churchId,
            'issued_at' => now()->toIso8601String(),
            'expires_at' => now()->addHours($this->expiryHours)->toIso8601String(),
        ];

        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        return Crypt::encryptString($json);
    }

    public function decryptToken(string $token): ?array
    {
        // legacy links were signed "<encrypted>.<hmac>"; the split keeps them readable
        $encrypted = explode('.', $token, 2)[0];

        try {
            $json = Crypt::decryptString($encrypted);
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            return null;
        }

        if (! isset($payload['expires_at'])) {
            return null;
        }

        $expiresAt = Carbon::parse($payload['expires_at']);
        if ($expiresAt->isPast()) {
            return null;
        }

        return $payload;
    }

    public function resolveChild(array $payload): ?Child
    {
        if (empty($payload['child_id'])) {
            return null;
        }

        $query = Child::withoutGlobalScopes()->where('id', $payload['child_id']);

        if (! empty($payload['churches_id'])) {
            $query->where('churches_id', $payload['churches_id']);
        }

        return $query->first();
    }
}
