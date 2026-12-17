<?php

namespace App\Models\Payment;

use App\Traits\BelongsToChurch;
use Illuminate\Database\Eloquent\Model;

class PaymentError extends Model
{
    use BelongsToChurch;

    protected $fillable = [
        'churches_id',
        'payment_intent_id',
        'child_id',
        'gateway',
        'gateway_transaction_id',
        'error_code',
        'error_message',
        'raw_response',
    ];

    protected $casts = [
        'raw_response' => 'array',
    ];
}
