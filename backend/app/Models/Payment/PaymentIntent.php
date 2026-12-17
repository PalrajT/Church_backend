<?php

namespace App\Models\Payment;

use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentIntent extends Model
{
    use BelongsToChurch;

    protected $fillable = [
        'churches_id',
        'child_id',
        'unique_reference',
        'expected_amount',
        'currency',
        'handling_fee',
        'service_charge',
        'gateway',
        'status',
        'gateway_transaction_id',
        'gateway_response',
        'metadata',
    ];

    protected $casts = [
        'expected_amount' => 'decimal:2',
        'handling_fee' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'gateway_response' => 'array',
        'metadata' => 'array',
    ];

    protected $appends = ['service_charge'];

    public function getServiceChargeAttribute(): float
    {
        return (float) ($this->attributes['service_charge'] ?? $this->handling_fee ?? 0);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class, 'child_id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class, 'payment_intent_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['completed', 'failed', 'cancelled'], true);
    }

    public function isPayable(): bool
    {
        return in_array($this->status, ['created', 'pending', 'waiting'], true);
    }
}
