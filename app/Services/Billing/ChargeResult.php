<?php

namespace App\Services\Billing;

/**
 * Outcome of charging a stored card. "Unknown" is its own case because a
 * timeout may still have taken the money, and must not lead to a second charge.
 */
final readonly class ChargeResult
{
    private function __construct(
        public string $outcome,
        public ?string $gatewayPaymentId = null,
        public ?string $message = null,
    ) {}

    public static function paid(string $gatewayPaymentId): self
    {
        return new self('paid', $gatewayPaymentId);
    }

    public static function declined(string $message): self
    {
        return new self('declined', message: $message);
    }

    public static function unknown(string $message): self
    {
        return new self('unknown', message: $message);
    }
}
