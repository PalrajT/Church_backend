<?php

namespace App\Helpers\Payment;

class PaymentResult
{
    public function __construct(
        public readonly string $status,
        public readonly float $amount,
        public readonly string $currency,
        public readonly string $gatewayTransactionId,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly ?array $rawResponse = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === 'approved';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isWaiting(): bool
    {
        return $this->status === 'waiting';
    }

    public static function approved(string $gatewayTxnId, float $amount, string $currency, ?array $raw = null): self
    {
        return new self('approved', $amount, $currency, $gatewayTxnId, rawResponse: $raw);
    }

    public static function failed(string $gatewayTxnId, float $amount, string $currency, ?string $errorCode = null, ?string $errorMessage = null, ?array $raw = null): self
    {
        return new self('failed', $amount, $currency, $gatewayTxnId, errorCode: $errorCode, errorMessage: $errorMessage, rawResponse: $raw);
    }

    public static function waiting(string $gatewayTxnId, float $amount, string $currency, ?array $raw = null): self
    {
        return new self('waiting', $amount, $currency, $gatewayTxnId, rawResponse: $raw);
    }
}
