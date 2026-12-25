<?php

namespace App\Console\Commands;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Billing\PaymentProcessor;
use App\Services\Billing\SubscriptionService;
use App\Services\NotificationCentre;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

#[Signature('billing:run')]
#[Description('Renew due subscriptions, retry failed payments, end those past their grace period and send reminders')]
class RunBilling extends Command
{
    public function handle(SubscriptionService $subscriptions, PaymentProcessor $payments, NotificationCentre $notifications, Settings $settings): int
    {
        $collect = function (Subscription $subscription) use ($subscriptions, $payments): void {
            $payment = $subscriptions->handlePeriodEnd($subscription);

            if ($payment !== null) {
                $payments->charge($payment);
            }
        };

        // A renewal sent to the gateway with no answer keeps status Active, so
        // it comes round again here; charge() refuses it while it is unresolved.
        $this->each('renewed', Subscription::whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing])->where('current_period_end', '<=', now()), $collect);

        $this->each('retried', Subscription::where('status', SubscriptionStatus::PastDue)->where('next_retry_at', '<=', now())->where('grace_ends_at', '>', now()), $collect);

        $this->each('expired', Subscription::where('status', SubscriptionStatus::PastDue)->where('grace_ends_at', '<=', now()),
            fn (Subscription $subscription) => $subscriptions->end($subscription, SubscriptionStatus::Expired, 'expired'));

        $soon = now()->addDays($settings->integer('billing.reminder_days'));
        $this->each('reminded', Subscription::where('cancel_at_period_end', false)->whereBetween('current_period_end', [now(), $soon])
            ->where(fn (Builder $query) => $query->where('status', SubscriptionStatus::Trialing)
                ->orWhere(fn (Builder $q) => $q->where('status', SubscriptionStatus::Active)->where(fn (Builder $w) => $w->where('billing_interval', BillingInterval::Year)->orWhereNull('gateway_token')))),
            function (Subscription $subscription) use ($subscriptions, $notifications): void {
                $key = "billing-reminder:{$subscription->id}:{$subscription->current_period_end?->getTimestamp()}";

                if (Cache::add($key, true, now()->addDays(60))) {
                    $list = ($subscription->pendingPlan ?? $subscription->plan)->priceFor($subscription->pending_interval ?? $subscription->billing_interval);
                    $coupon = $subscription->coupon_payments_left === 0 ? null : $subscription->coupon;
                    $notifications->renewalReminder($subscription, $list - $subscriptions->discount($list, $coupon), $subscription->status === SubscriptionStatus::Trialing);
                }
            });

        return self::SUCCESS;
    }

    /**
     * One failure must not stop everyone else's renewal.
     *
     * @param  Builder<Subscription>  $query
     * @param  callable(Subscription): void  $work
     */
    private function each(string $label, Builder $query, callable $work): void
    {
        $done = 0;

        foreach ($query->pluck('id')->map(intval(...)) as $id) {
            try {
                $work(Subscription::findOrFail($id));
                $done++;
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Subscription {$id}: {$exception->getMessage()}");
            }
        }

        $this->line("{$done} {$label}");
    }
}
