<?php

namespace App\Models\Child;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PaymentVerification extends Model
{
    protected $fillable = [
        'child_id',
        'email',
        'token',
        'verified_at',
        'expires_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Generate a new verification token for a child.
     */
    public static function createVerification(int $childId, string $email): self
    {
        return self::create([
            'child_id' => $childId,
            'email' => $email,
            'token' => Str::random(64),
            'expires_at' => now()->addMinutes(30),
        ]);
    }

    /**
     * Check if the token is valid (not expired and not yet verified).
     */
    public function isValid(): bool
    {
        return $this->expires_at->isFuture() && $this->verified_at === null;
    }

    /**
     * Mark as verified.
     */
    public function markVerified(): void
    {
        $this->update(['verified_at' => now()]);
    }

    /**
     * Get the child relation.
     */
    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }
}
