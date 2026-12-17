<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentIntent;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    /**
     * Create a payment checkout session or request payload on the gateway.
     *
     * @param  PaymentIntent  $intent
     * @param  array  $context
     * @return array
     */
    public function createPayment(PaymentIntent $intent, array $context): array;

    /**
     * Verify the authenticity/signature of an incoming callback or webhook.
     *
     * @param  Request  $request
     * @return bool
     */
    public function verifyCallback(Request $request): bool;

    /**
     * Normalize incoming callback or webhook into a unified PaymentResult.
     *
     * @param  Request  $request
     * @return PaymentResult|null
     */
    public function normalizeCallback(Request $request): ?PaymentResult;

    /**
     * Query gateway directly for the current payment status.
     *
     * @param  string  $transactionId
     * @return PaymentResult|null
     */
    public function queryPayment(string $transactionId): ?PaymentResult;

    /**
     * Get the gateway provider identifier (e.g., 'stripe', 'aib').
     *
     * @return string
     */
    public function getName(): string;
}

