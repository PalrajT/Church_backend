<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentError;
use Illuminate\Support\Facades\Log;

class PaymentErrorService
{
    public function record(array $data): PaymentError
    {
        $error = PaymentError::create([
            'churches_id' => $data['churches_id'] ?? null,
            'payment_intent_id' => $data['payment_intent_id'] ?? null,
            'child_id' => $data['child_id'] ?? null,
            'gateway' => $data['gateway'] ?? null,
            'gateway_transaction_id' => $data['gateway_transaction_id'] ?? null,
            'error_code' => $data['error_code'] ?? 'unknown',
            'error_message' => $data['error_message'] ?? null,
            'raw_response' => $data['raw_response'] ?? null,
        ]);

        Log::error('Payment error recorded', [
            'payment_error_id' => $error->id,
            'error_code' => $error->error_code,
            'churches_id' => $error->churches_id,
            'child_id' => $error->child_id,
            'gateway' => $error->gateway,
            'gateway_transaction_id' => $error->gateway_transaction_id,
        ]);

        return $error;
    }
}
