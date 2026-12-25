<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPayment;

interface PaymentGateway
{
    public function name(): string;

    /**
     * Where to send the therapist to pay, and the form fields to post there.
     *
     * @return array{action: string, fields: array<string, string>}
     */
    public function checkout(SubscriptionPayment $payment, string $itemName): array;

    /** @param array<int|string, string> $data */
    public function hasValidSignature(array $data): bool;

    /**
     * Ask the gateway itself whether it sent this notification.
     *
     * @param  array<string, string>  $data
     */
    public function confirmsNotification(array $data): bool;

    public function charge(string $token, SubscriptionPayment $payment, string $itemName): ChargeResult;

    /** Stop the gateway from ever charging this stored card again. */
    public function revokeToken(string $token): bool;
}
