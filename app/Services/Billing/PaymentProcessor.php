<?php

namespace App\Services\Billing;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\PaymentTransaction;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\AuditLogger;
use App\Services\NotificationCentre;
use App\Services\TherapistListingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns gateway answers into paid or failed payments. Every path is safe to
 * repeat: PayFast resends notifications, and a charge is reported both by its
 * API response and by a notification.
 */
class PaymentProcessor
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SubscriptionService $subscriptions,
        private readonly InvoiceService $invoices,
        private readonly NotificationCentre $notifications,
        private readonly TherapistListingService $listings,
        private readonly AuditLogger $audit,
    ) {}

    public function settle(SubscriptionPayment $payment, ?string $gatewayPaymentId, ?string $token = null, ?int $feeCents = null): bool
    {
        $settled = DB::transaction(function () use ($payment, $gatewayPaymentId, $token, $feeCents) {
            $locked = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true)) {
                return false;
            }

            $locked->update([
                'status' => PaymentStatus::Paid,
                'gateway_payment_id' => $gatewayPaymentId,
                'paid_at' => now(),
                'failure_reason' => null,
            ]);
            $this->transaction($locked, 'payment', 'paid', $gatewayPaymentId, fee: $feeCents);
            $this->subscriptions->applyPaidPayment($locked, $token);
            $this->invoices->issue($locked);

            return true;
        });

        if ($settled) {
            $payment->refresh();
            $therapist = $payment->therapist;
            $this->listings->refresh($therapist->unsetRelation('subscription'));
            $this->notifications->paymentReceived($payment);
        }

        return $settled;
    }

    public function fail(SubscriptionPayment $payment, string $reason, ?string $gatewayPaymentId = null): void
    {
        $failed = DB::transaction(function () use ($payment, $reason, $gatewayPaymentId) {
            $locked = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [PaymentStatus::Pending, PaymentStatus::Processing], true)) {
                return false;
            }

            $locked->update(['status' => PaymentStatus::Failed, 'failure_reason' => Str::limit($reason, 250)]);
            $this->transaction($locked, 'payment', 'failed', $gatewayPaymentId, $reason);

            return true;
        });

        if ($failed && $payment->purpose === PaymentPurpose::Renewal) {
            $this->subscriptions->markPastDue($payment->subscription->refresh(), $reason);
        }
    }

    /** Charge the stored card for a renewal or an upgrade. */
    public function charge(SubscriptionPayment $payment): ChargeResult
    {
        $subscription = $payment->subscription;
        $token = $subscription->gateway_token;

        // Claim the payment first, so two workers cannot both charge it.
        $claimed = SubscriptionPayment::whereKey($payment->id)
            ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Failed])
            ->update(['status' => PaymentStatus::Processing, 'last_attempt_at' => now(), 'attempts' => DB::raw('attempts + 1')]);

        if ($claimed === 0) {
            return ChargeResult::unknown('This payment is already being processed.');
        }

        $payment->refresh();

        if ($payment->amount_cents === 0) {
            $this->settle($payment, null);

            return ChargeResult::paid('');
        }

        if ($token === null) {
            $this->fail($payment, 'There is no card on file.');

            return ChargeResult::declined('There is no card on file.');
        }

        $result = $this->gateway->charge($token, $payment, $this->itemName($payment));

        match ($result->outcome) {
            'paid' => $this->settle($payment, $result->gatewayPaymentId),
            'declined' => $this->fail($payment, (string) $result->message),
            // Left as processing. The notification settles it, or an administrator does.
            default => $this->reportUnknown($payment, $result),
        };

        return $result;
    }

    public function refund(SubscriptionPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $payment->update(['status' => PaymentStatus::Refunded]);
            $this->transaction($payment, 'refund', 'refunded', null, $reason, -$payment->amount_cents);
        });
        $this->audit->record('billing.refund_recorded', $payment, $reason);
    }

    public function itemName(SubscriptionPayment $payment): string
    {
        return "Therapista {$payment->plan->name} - {$payment->billing_interval->label()}";
    }

    /** @return array{action: string, fields: array<string, string>} */
    public function checkout(SubscriptionPayment $payment): array
    {
        return $this->gateway->checkout($payment, $this->itemName($payment));
    }

    private function reportUnknown(SubscriptionPayment $payment, ChargeResult $result): void
    {
        $this->transaction($payment, 'payment', 'unknown', null, $result->message);
        // Keep access while the outcome is unclear, and make sure a person looks at it.
        Subscription::whereKey($payment->subscription_id)->update(['next_retry_at' => null]);
        $this->notifications->operations('Payment outcome unknown', "Payment {$payment->reference} was sent to {$payment->gateway} but the answer was lost: {$result->message} Check the gateway dashboard, then settle or fail it under Admin, Payments.");
    }

    private function transaction(SubscriptionPayment $payment, string $type, string $status, ?string $reference, ?string $message = null, ?int $amount = null, ?int $fee = null): void
    {
        PaymentTransaction::create([
            'subscription_payment_id' => $payment->id,
            'gateway' => $payment->gateway ?? 'manual',
            'type' => $type,
            'gateway_reference' => $reference,
            'amount_cents' => $amount ?? $payment->amount_cents,
            'fee_cents' => $fee,
            'status' => $status,
            'message' => $message === null ? null : Str::limit($message, 490),
        ]);
    }
}
