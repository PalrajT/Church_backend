<?php

namespace App\Helpers\Payment;

use App\Models\Child\Receipt;

class FinalizationResult
{
    public function __construct(
        public readonly string $status,
        public readonly ?Receipt $receipt = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
    ) {}

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    public static function success(Receipt $receipt): self
    {
        return new self('success', $receipt);
    }

    public static function alreadyProcessed(): self
    {
        return new self('already_processed');
    }

    public static function invalidPayment(): self
    {
        return new self('invalid_payment', errorCode: 'invalid_payment', errorMessage: 'Payment intent not found.');
    }

    public static function failed(?string $code, ?string $message): self
    {
        return new self('failed', errorCode: $code, errorMessage: $message);
    }

    public static function waiting(): self
    {
        return new self('waiting');
    }

    public static function rejected(string $message): self
    {
        return new self('rejected', errorCode: 'rejected', errorMessage: $message);
    }

    public static function error(string $message): self
    {
        return new self('error', errorCode: 'error', errorMessage: $message);
    }
}
