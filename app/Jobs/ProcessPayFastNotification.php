<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\SubscriptionPayment;
use App\Models\WebhookEvent;
use App\Services\Billing\PaymentGateway;
use App\Services\Billing\PaymentProcessor;
use App\Services\NotificationCentre;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** The signature was checked on receipt. This does the remaining checks and acts. */
class ProcessPayFastNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900, 3600];

    public function __construct(public readonly int $eventId) {}

    public function handle(PaymentGateway $gateway, PaymentProcessor $processor): void
    {
        $event = WebhookEvent::findOrFail($this->eventId);

        if ($event->status === 'processed') {
            return;
        }

        /** @var array<string, string> $data */
        $data = $event->payload;

        if (! $gateway->confirmsNotification($data)) {
            $this->reject($event, 'PayFast did not confirm this notification.');

            return;
        }

        $payment = SubscriptionPayment::where('reference', $data['m_payment_id'] ?? '')->first();

        if ($payment === null) {
            $this->reject($event, 'No payment has this reference.');

            return;
        }

        $status = $data['payment_status'] ?? '';

        if ($status === 'COMPLETE') {
            if (Money::fromRand($data['amount_gross'] ?? '0') !== $payment->amount_cents) {
                $this->reject($event, "Expected {$payment->amount_cents} cents, received R".($data['amount_gross'] ?? '0').'.');

                return;
            }

            if ($payment->status === PaymentStatus::Paid && $payment->gateway_payment_id !== null && $payment->gateway_payment_id !== $data['pf_payment_id']) {
                $this->reject($event, 'This payment was already settled by a different transaction. Refund the duplicate.');

                return;
            }

            $processor->settle($payment, $data['pf_payment_id'], ($data['token'] ?? '') ?: null, abs(Money::fromRand($data['amount_fee'] ?? '0')));
        } elseif ($status === 'FAILED') {
            $processor->fail($payment, 'The payment was declined.', $data['pf_payment_id'] ?? null);
        }

        $event->update(['status' => 'processed', 'processed_at' => now(), 'error' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        WebhookEvent::whereKey($this->eventId)->update(['status' => 'failed', 'error' => str($exception?->getMessage())->limit(490)]);
        app(NotificationCentre::class)->operations('Payment notification failed', "Webhook event {$this->eventId} could not be processed: {$exception?->getMessage()}");
    }

    private function reject(WebhookEvent $event, string $reason): void
    {
        $event->update(['status' => 'rejected', 'error' => $reason, 'processed_at' => now()]);
        app(NotificationCentre::class)->operations('Payment notification rejected', "Webhook event {$event->id}: {$reason}");
    }
}
