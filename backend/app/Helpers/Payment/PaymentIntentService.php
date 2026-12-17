<?php

namespace App\Helpers\Payment;

use App\Models\Payment\PaymentIntent;
use Illuminate\Support\Str;

class PaymentIntentService
{
    private const VALID_TRANSITIONS = [
        'created' => ['pending', 'cancelled'],
        'pending' => ['completed', 'failed', 'waiting', 'cancelled'],
        'waiting' => ['completed', 'failed', 'cancelled'],
        'completed' => [],
        'failed' => [],
        'cancelled' => [],
    ];

    public function create(array $data): PaymentIntent
    {
        $serviceCharge = (float) ($data['service_charge'] ?? $data['handling_fee'] ?? 0);

        return PaymentIntent::create([
            'churches_id' => $data['churches_id'],
            'child_id' => $data['child_id'] ?? null,
            'unique_reference' => Str::uuid()->toString(),
            'expected_amount' => $data['expected_amount'],
            'currency' => $data['currency'] ?? 'EUR',
            'handling_fee' => $serviceCharge,
            'service_charge' => $serviceCharge,
            'gateway' => $data['gateway'] ?? 'stripe',
            'status' => 'created',
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    public function findByReference(string $reference): ?PaymentIntent
    {
        return PaymentIntent::where('unique_reference', $reference)->first();
    }

    public function findByGatewayTransactionId(string $gateway, string $gatewayTxnId): ?PaymentIntent
    {
        return PaymentIntent::where('gateway', $gateway)
            ->where('gateway_transaction_id', $gatewayTxnId)
            ->first();
    }

    public function markPending(PaymentIntent $intent): PaymentIntent
    {
        $this->guardTransition($intent, 'pending');

        $intent->update(['status' => 'pending']);

        return $intent->fresh();
    }

    public function markPendingWithGatewayId(PaymentIntent $intent, string $gatewayTxnId): PaymentIntent
    {
        $this->guardTransition($intent, 'pending');

        $intent->update([
            'status' => 'pending',
            'gateway_transaction_id' => $gatewayTxnId,
        ]);

        return $intent->fresh();
    }

    public function markCompleted(PaymentIntent $intent, string $gatewayTxnId, ?array $gatewayResponse = null): PaymentIntent
    {
        $this->guardTransition($intent, 'completed');

        $intent->update([
            'status' => 'completed',
            'gateway_transaction_id' => $gatewayTxnId,
            'gateway_response' => $gatewayResponse,
        ]);

        return $intent->fresh();
    }

    public function markFailed(PaymentIntent $intent, ?array $gatewayResponse = null): PaymentIntent
    {
        $this->guardTransition($intent, 'failed');

        $intent->update([
            'status' => 'failed',
            'gateway_response' => $gatewayResponse,
        ]);

        return $intent->fresh();
    }

    public function markWaiting(PaymentIntent $intent, ?string $gatewayTxnId = null): PaymentIntent
    {
        $this->guardTransition($intent, 'waiting');

        $intent->update([
            'status' => 'waiting',
            'gateway_transaction_id' => $gatewayTxnId,
        ]);

        return $intent->fresh();
    }

    private function guardTransition(PaymentIntent $intent, string $toStatus): void
    {
        $allowed = self::VALID_TRANSITIONS[$intent->status] ?? [];

        if (! in_array($toStatus, $allowed, true)) {
            throw new \DomainException(
                "Invalid status transition from '{$intent->status}' to '{$toStatus}'."
            );
        }
    }
}
