<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Services\AuditLogger;
use App\Services\NotificationCentre;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The life of a subscription. Money moving is handled by PaymentProcessor. */
class SubscriptionService
{
    /** PayFast does not accept card payments below R5. */
    private const MINIMUM_CHARGE_CENTS = 500;

    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly TherapistListingService $listings,
        private readonly NotificationCentre $notifications,
        private readonly PaymentGateway $gateway,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Choose a plan for the first time, or again after a subscription ended.
     * Returns the payment to make, or null when a free trial started instead.
     */
    public function subscribe(Therapist $therapist, SubscriptionPlan $plan, BillingInterval $interval, ?string $couponCode = null): ?SubscriptionPayment
    {
        $this->ensurePlanFits($therapist, $plan);
        $coupon = $couponCode ? $this->findCoupon($therapist, $couponCode, $plan, $interval) : null;

        $payment = DB::transaction(function () use ($therapist, $plan, $interval, $coupon) {
            Therapist::whereKey($therapist->id)->lockForUpdate()->first();
            $subscription = Subscription::where('therapist_id', $therapist->id)->first();

            if ($subscription !== null && $subscription->grantsAccess() && $subscription->status !== SubscriptionStatus::PastDue) {
                throw new BillingException('You already have a subscription. Use change package instead.');
            }

            $isFirst = $subscription === null || $subscription->started_at === null;
            $trialDays = $isFirst ? max($plan->trial_days, $coupon->trial_days ?? 0) : 0;

            $subscription ??= new Subscription(['therapist_id' => $therapist->id]);
            $from = $subscription->status ?? null;
            $subscription->fill([
                'subscription_plan_id' => $plan->id,
                'billing_interval' => $interval,
                'pending_plan_id' => null,
                'pending_interval' => null,
                'cancel_at_period_end' => false,
            ]);

            if ($from !== SubscriptionStatus::PastDue) {
                $subscription->status = SubscriptionStatus::Pending;
            }

            $this->attachCoupon($subscription, $coupon);

            if ($trialDays > 0) {
                $subscription->fill([
                    'status' => SubscriptionStatus::Trialing,
                    'started_at' => now(),
                    'trial_ends_at' => now()->addDays($trialDays),
                    'current_period_start' => now(),
                    'current_period_end' => now()->addDays($trialDays),
                ])->save();
                $this->log($subscription, 'trial_started', $from, note: "{$trialDays} days");
                $this->redeem($subscription, $coupon);

                return null;
            }

            $subscription->save();
            $this->log($subscription, 'checkout_started', $from);

            return $this->openPayment($subscription, $plan, $interval, PaymentPurpose::Initial, $coupon);
        });

        $therapist->unsetRelation('subscription');
        $this->listings->refresh($therapist);

        return $payment;
    }

    /** Pay now for an overdue subscription, or early during a trial, and store a new card. */
    public function payNow(Subscription $subscription): SubscriptionPayment
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::PastDue, SubscriptionStatus::Pending, SubscriptionStatus::Active], true)) {
            throw new BillingException('This subscription has ended. Choose a package to start again.');
        }

        if ($subscription->status === SubscriptionStatus::Active && $subscription->gateway_token !== null) {
            throw new BillingException('Your subscription is paid up. The next payment is taken automatically.');
        }

        return DB::transaction(fn () => $this->openPayment(
            $subscription,
            $subscription->plan,
            $subscription->billing_interval,
            PaymentPurpose::Initial,
            $this->activeCoupon($subscription),
        ));
    }

    /**
     * Upgrades start now and are charged less the unused part of what was
     * already paid. Anything else waits for the end of the paid period.
     *
     * @return array{mode: 'scheduled'|'applied'|'payment', payment: SubscriptionPayment|null}
     */
    public function change(Subscription $subscription, SubscriptionPlan $plan, BillingInterval $interval): array
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)) {
            throw new BillingException('Settle your outstanding payment before changing package.');
        }

        if ($subscription->subscription_plan_id === $plan->id && $subscription->billing_interval === $interval) {
            throw new BillingException('You are already on this package.');
        }

        $this->ensurePlanFits($subscription->therapist, $plan);
        $current = $subscription->plan;

        $isUpgrade = $plan->rank > $current->rank
            || ($plan->rank === $current->rank && $interval === BillingInterval::Year && $subscription->billing_interval === BillingInterval::Month);

        if ($subscription->status === SubscriptionStatus::Trialing) {
            $this->applyPlan($subscription, $plan, $interval, 'plan_changed');

            return ['mode' => 'applied', 'payment' => null];
        }

        if (! $isUpgrade) {
            $subscription->update(['pending_plan_id' => $plan->id, 'pending_interval' => $interval]);
            $this->log($subscription, 'downgrade_scheduled', $subscription->status, toPlan: $plan);

            return ['mode' => 'scheduled', 'payment' => null];
        }

        $payment = DB::transaction(fn () => $this->openPayment(
            $subscription, $plan, $interval, PaymentPurpose::Upgrade,
            $this->activeCoupon($subscription), $this->unusedCredit($subscription),
        ));

        return ['mode' => 'payment', 'payment' => $payment];
    }

    public function cancelScheduledChange(Subscription $subscription): void
    {
        $subscription->update(['pending_plan_id' => null, 'pending_interval' => null]);
        $this->log($subscription, 'scheduled_change_removed', $subscription->status);
    }

    /** Stop renewing. Paid time is kept to the end of the period. */
    public function cancel(Subscription $subscription, ?string $reason = null): void
    {
        if ($subscription->status === SubscriptionStatus::Pending) {
            $this->end($subscription, SubscriptionStatus::Cancelled, 'cancelled', $reason);

            return;
        }

        if ($subscription->status === SubscriptionStatus::PastDue) {
            $this->end($subscription, SubscriptionStatus::Cancelled, 'cancelled', $reason);

            return;
        }

        if (! $subscription->grantsAccess()) {
            throw new BillingException('This subscription has already ended.');
        }

        $subscription->update(['cancel_at_period_end' => true, 'cancelled_at' => now()]);
        $this->log($subscription, 'cancellation_requested', $subscription->status, note: $reason);
        $this->notifications->subscriptionCancelled($subscription);
    }

    public function resume(Subscription $subscription): void
    {
        if (! $subscription->cancel_at_period_end || ! $subscription->grantsAccess()) {
            throw new BillingException('There is no cancellation to undo.');
        }

        $subscription->update(['cancel_at_period_end' => false, 'cancelled_at' => null]);
        $this->log($subscription, 'cancellation_withdrawn', $subscription->status);
    }

    /** Called once, inside the settling transaction, when a payment has been received. */
    public function applyPaidPayment(SubscriptionPayment $payment, ?string $token): void
    {
        $subscription = Subscription::whereKey($payment->subscription_id)->lockForUpdate()->firstOrFail();
        $from = $subscription->status;
        $fromPlan = $subscription->subscription_plan_id;

        $start = $this->periodStart($subscription, $payment);
        $end = $payment->billing_interval->addTo($start);

        $subscription->fill([
            'subscription_plan_id' => $payment->subscription_plan_id,
            'billing_interval' => $payment->billing_interval,
            'status' => $from === SubscriptionStatus::Suspended ? SubscriptionStatus::Suspended : SubscriptionStatus::Active,
            'started_at' => $subscription->started_at ?? now(),
            'current_period_start' => $start,
            'current_period_end' => $end,
            'pending_plan_id' => null,
            'pending_interval' => null,
            'grace_ends_at' => null,
            'failed_attempts' => 0,
            'next_retry_at' => null,
            'ended_at' => null,
            'gateway' => $payment->gateway,
        ]);

        if ($token !== null) {
            $subscription->gateway_token = $token;
        }

        if ($payment->coupon_id !== null) {
            $this->redeem($subscription, $payment->coupon);

            if ($subscription->coupon_payments_left !== null) {
                $subscription->coupon_payments_left = max(0, $subscription->coupon_payments_left - 1);
            }
        }

        $subscription->save();
        $payment->update(['period_start' => $start, 'period_end' => $end]);

        $event = match ($payment->purpose) {
            PaymentPurpose::Initial, PaymentPurpose::CardSetup => 'activated',
            PaymentPurpose::Renewal => 'renewed',
            PaymentPurpose::Upgrade => 'upgraded',
        };
        $this->log($subscription, $event, $from, fromPlanId: $fromPlan);
    }

    /** The scheduler found that the paid period or trial is over. */
    public function handlePeriodEnd(Subscription $subscription): ?SubscriptionPayment
    {
        if ($subscription->cancel_at_period_end) {
            $this->end($subscription, SubscriptionStatus::Cancelled, 'cancelled');

            return null;
        }

        $plan = $subscription->pendingPlan ?? $subscription->plan;
        $interval = $subscription->pending_interval ?? $subscription->billing_interval;

        if ($subscription->gateway_token === null) {
            $this->markPastDue($subscription, $subscription->status === SubscriptionStatus::Trialing
                ? 'Your free trial has ended.' : 'We do not have a card on file for your renewal.');

            return null;
        }

        return DB::transaction(function () use ($subscription, $plan, $interval) {
            Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            $open = $subscription->payments()->where('purpose', PaymentPurpose::Renewal)
                ->where('period_start', $subscription->current_period_end)
                ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Processing, PaymentStatus::Failed])
                ->first();

            return $open ?? $this->openPayment(
                $subscription, $plan, $interval, PaymentPurpose::Renewal,
                $this->activeCoupon($subscription), periodStart: $subscription->current_period_end,
            );
        });
    }

    public function markPastDue(Subscription $subscription, string $reason): void
    {
        $from = $subscription->status;
        $graceStart = $subscription->current_period_end ?? CarbonImmutable::now();

        $subscription->fill([
            'status' => SubscriptionStatus::PastDue,
            'grace_ends_at' => $subscription->grace_ends_at ?? $graceStart->addDays($this->settings->integer('billing.grace_days')),
            'failed_attempts' => $subscription->failed_attempts + 1,
        ]);
        $subscription->next_retry_at = $subscription->gateway_token === null ? null : $this->nextRetry($subscription, $graceStart);
        $subscription->save();

        $this->log($subscription, 'payment_failed', $from, note: $reason);
        $this->listings->refresh($subscription->therapist);
        $this->notifications->paymentFailed($subscription, $reason);
    }

    /** End access. Profile, bookings and history are all kept. */
    public function end(Subscription $subscription, SubscriptionStatus $status, string $event, ?string $note = null): void
    {
        $from = $subscription->status;
        $token = $subscription->gateway_token;

        $subscription->update([
            'status' => $status,
            'ended_at' => now(),
            'next_retry_at' => null,
            'grace_ends_at' => null,
            'cancel_at_period_end' => false,
            'gateway_token' => null,
        ]);

        if ($token !== null && ! $this->gateway->revokeToken($token)) {
            $this->audit->record('billing.token_revoke_failed', $subscription, 'The stored card must be cancelled in the gateway dashboard.');
        }

        $this->log($subscription, $event, $from, note: $note);
        $this->listings->refresh($subscription->therapist->unsetRelation('subscription'));

        if ($from !== SubscriptionStatus::Pending) {
            $this->notifications->subscriptionEnded($subscription);
        }
    }

    // Administrator actions -----------------------------------------------------

    /** Give a therapist a plan, or more time on one, without a payment. */
    public function grant(Therapist $therapist, SubscriptionPlan $plan, int $days, string $reason): Subscription
    {
        $subscription = $therapist->subscription ?? new Subscription([
            'therapist_id' => $therapist->id, 'billing_interval' => BillingInterval::Month,
        ]);
        $from = $subscription->status ?? null;
        $fromPlan = $subscription->subscription_plan_id;
        $base = $subscription->exists && $subscription->grantsAccess() && $subscription->current_period_end?->isFuture()
            ? $subscription->current_period_end : CarbonImmutable::now();

        $subscription->fill([
            'subscription_plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'started_at' => $subscription->started_at ?? now(),
            'current_period_start' => $subscription->current_period_start ?? now(),
            'current_period_end' => $base->addDays($days),
            'grace_ends_at' => null,
            'failed_attempts' => 0,
            'next_retry_at' => null,
            'ended_at' => null,
        ])->save();

        $this->log($subscription, 'extended', $from, fromPlanId: $fromPlan, note: "{$days} days: {$reason}");
        $this->listings->refresh($therapist->unsetRelation('subscription'));

        return $subscription;
    }

    public function suspend(Subscription $subscription, string $reason): void
    {
        $from = $subscription->status;
        $subscription->update(['status' => SubscriptionStatus::Suspended, 'next_retry_at' => null]);
        $this->log($subscription, 'suspended', $from, note: $reason);
        $this->listings->refresh($subscription->therapist->unsetRelation('subscription'));
    }

    public function reactivate(Subscription $subscription, string $reason): void
    {
        if ($subscription->status !== SubscriptionStatus::Suspended) {
            throw new BillingException('Only a suspended subscription can be reactivated. Use extend instead.');
        }

        $status = $subscription->current_period_end?->isFuture() ? SubscriptionStatus::Active : SubscriptionStatus::Expired;
        $subscription->update(['status' => $status]);
        $this->log($subscription, 'reactivated', SubscriptionStatus::Suspended, note: $reason);
        $this->listings->refresh($subscription->therapist->unsetRelation('subscription'));
    }

    // Coupons -------------------------------------------------------------------

    public function findCoupon(Therapist $therapist, string $code, SubscriptionPlan $plan, BillingInterval $interval): Coupon
    {
        $coupon = Coupon::where('code', Str::upper(trim($code)))->where('is_active', true)->first();

        $usable = $coupon !== null
            && ($coupon->starts_at === null || $coupon->starts_at->isPast())
            && ($coupon->ends_at === null || $coupon->ends_at->isFuture())
            && ($coupon->max_redemptions === null || $coupon->redemptions()->count() < $coupon->max_redemptions)
            && ! $coupon->redemptions()->where('therapist_id', $therapist->id)->exists();

        if (! $usable) {
            throw new BillingException('This promotional code is not valid or has already been used.');
        }

        if (($coupon->subscription_plan_id !== null && $coupon->subscription_plan_id !== $plan->id)
            || ($coupon->billing_interval !== null && $coupon->billing_interval !== $interval)) {
            throw new BillingException('This promotional code does not apply to the package you chose.');
        }

        return $coupon;
    }

    public function discount(int $listCents, ?Coupon $coupon): int
    {
        return match ($coupon?->type) {
            'percent' => min($listCents, (int) round($listCents * $coupon->value / 100)),
            'fixed' => min($listCents, $coupon->value),
            default => 0,
        };
    }

    // Internals -----------------------------------------------------------------

    private function openPayment(
        Subscription $subscription,
        SubscriptionPlan $plan,
        BillingInterval $interval,
        PaymentPurpose $purpose,
        ?Coupon $coupon = null,
        int $credit = 0,
        ?CarbonImmutable $periodStart = null,
    ): SubscriptionPayment {
        // An abandoned checkout is closed here, yet still honoured if it is paid later.
        $subscription->payments()->where('status', PaymentStatus::Pending)->update(['status' => PaymentStatus::Cancelled]);

        $list = $plan->priceFor($interval);
        $discount = $this->discount($list, $coupon);
        $credit = min($credit, $list - $discount);
        $amount = $list - $discount - $credit;

        if ($amount > 0 && $amount < self::MINIMUM_CHARGE_CENTS) {
            $credit = max(0, $credit - (self::MINIMUM_CHARGE_CENTS - $amount));
            $amount = max($list - $discount - $credit, self::MINIMUM_CHARGE_CENTS);
        }

        return SubscriptionPayment::create([
            'reference' => (string) Str::uuid(),
            'subscription_id' => $subscription->id,
            'therapist_id' => $subscription->therapist_id,
            'subscription_plan_id' => $plan->id,
            'coupon_id' => $discount > 0 ? $coupon?->id : null,
            'billing_interval' => $interval,
            'purpose' => $purpose,
            'list_cents' => $list,
            'discount_cents' => $discount,
            'credit_cents' => $credit,
            'amount_cents' => $amount,
            'status' => PaymentStatus::Pending,
            'gateway' => $this->gateway->name(),
            'period_start' => $periodStart,
        ]);
    }

    private function periodStart(Subscription $subscription, SubscriptionPayment $payment): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        if ($payment->purpose === PaymentPurpose::Upgrade || $subscription->current_period_end === null) {
            return $now;
        }

        // Carry on from the old end date for early payments and during grace.
        return $subscription->grantsAccess() || $payment->purpose === PaymentPurpose::Renewal
            ? $subscription->current_period_end : $now;
    }

    private function unusedCredit(Subscription $subscription): int
    {
        $last = $subscription->payments()->where('status', PaymentStatus::Paid)->latest('paid_at')->latest('id')->first();

        if ($last === null || $last->period_start === null || $last->period_end === null || $last->period_end->isPast()) {
            return 0;
        }

        $total = $last->period_start->diffInSeconds($last->period_end);
        $left = max($last->period_start, CarbonImmutable::now())->diffInSeconds($last->period_end);

        // What the period was worth: money paid now plus credit carried into it.
        return (int) floor(($last->amount_cents + $last->credit_cents) * $left / max(1, $total));
    }

    private function applyPlan(Subscription $subscription, SubscriptionPlan $plan, BillingInterval $interval, string $event): void
    {
        $fromPlan = $subscription->subscription_plan_id;
        $subscription->update([
            'subscription_plan_id' => $plan->id, 'billing_interval' => $interval,
            'pending_plan_id' => null, 'pending_interval' => null,
        ]);
        $this->log($subscription, $event, $subscription->status, fromPlanId: $fromPlan);
        $this->listings->refresh($subscription->therapist->unsetRelation('subscription'));
    }

    private function nextRetry(Subscription $subscription, CarbonImmutable $due): ?CarbonImmutable
    {
        return collect(explode(',', $this->settings->string('billing.retry_days')))
            ->map(fn (string $day) => $due->addDays((int) trim($day)))
            ->first(fn (CarbonImmutable $date) => $date->isFuture() && $date->lessThan($subscription->grace_ends_at));
    }

    private function ensurePlanFits(Therapist $therapist, SubscriptionPlan $plan): void
    {
        if (! $plan->is_active || ! $plan->is_public) {
            throw new BillingException('This package is not available.');
        }

        $excess = $this->entitlements->excessFor($therapist, $plan);

        if ($excess !== []) {
            throw new BillingException(implode(' ', $excess).' Remove the extras first, or choose a larger package.');
        }
    }

    private function attachCoupon(Subscription $subscription, ?Coupon $coupon): void
    {
        $subscription->coupon_id = $coupon?->id;
        $subscription->coupon_payments_left = $coupon?->duration_payments;
    }

    private function activeCoupon(Subscription $subscription): ?Coupon
    {
        return $subscription->coupon_payments_left === 0 ? null : $subscription->coupon;
    }

    private function redeem(Subscription $subscription, ?Coupon $coupon): void
    {
        if ($coupon !== null) {
            CouponRedemption::firstOrCreate(
                ['coupon_id' => $coupon->id, 'therapist_id' => $subscription->therapist_id],
                ['subscription_id' => $subscription->id],
            );
        }
    }

    private function log(
        Subscription $subscription,
        string $event,
        ?SubscriptionStatus $from,
        ?int $fromPlanId = null,
        ?SubscriptionPlan $toPlan = null,
        ?string $note = null,
    ): void {
        $subscription->history()->create([
            'event' => $event,
            'from_status' => $from?->value,
            'to_status' => $subscription->status->value,
            'from_plan_id' => $fromPlanId ?? $subscription->subscription_plan_id,
            'to_plan_id' => $toPlan->id ?? $subscription->subscription_plan_id,
            'actor_id' => Auth::id(),
            'note' => $note === null ? null : Str::limit($note, 490),
        ]);
    }
}
