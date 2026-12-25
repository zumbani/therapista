<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\BillingInterval;
use App\Enums\PaymentStatus;
use App\Exceptions\BillingException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Marketplace\DirectoryController;
use App\Models\Invoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentProcessor;
use App\Services\Billing\SubscriptionService;
use App\Services\SetupProgress;
use App\Services\SubscriptionEntitlementService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly PaymentProcessor $payments,
    ) {}

    public function show(Therapist $therapist, SetupProgress $progress, SubscriptionEntitlementService $entitlements): Response
    {
        $subscription = $therapist->subscription?->load(['plan', 'pendingPlan', 'coupon']);
        $date = fn ($value) => $value?->setTimezone(config('therapista.timezone'))->format('j F Y');

        return Inertia::render('therapist/Subscription', [
            'setup' => $progress->for($therapist),
            'comparison' => DirectoryController::plans(),
            'excess' => SubscriptionPlan::where('is_active', true)->where('is_public', true)->get()->mapWithKeys(fn (SubscriptionPlan $plan) => [$plan->key => $entitlements->excessFor($therapist, $plan)]),
            'subscription' => $subscription === null ? null : [
                'plan' => $subscription->plan->key, 'plan_name' => $subscription->plan->name, 'interval' => $subscription->billing_interval->value,
                'status' => $subscription->status->value, 'status_label' => $subscription->status->label(), 'has_access' => $subscription->grantsAccess(),
                'period_end' => $date($subscription->current_period_end), 'trial_ends' => $date($subscription->trial_ends_at), 'grace_ends' => $date($subscription->grace_ends_at),
                'cancelling' => $subscription->cancel_at_period_end, 'has_card' => $subscription->gateway_token !== null,
                'pending_plan' => $subscription->pendingPlan?->name, 'coupon' => $subscription->coupon?->code,
                'started' => $subscription->started_at !== null,
            ],
            'payments' => $therapist->payments()->with(['plan', 'invoice'])->latest()->limit(24)->get()->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->id, 'date' => $date($payment->paid_at ?? $payment->created_at), 'description' => $this->payments->itemName($payment),
                'amount' => Money::format($payment->amount_cents), 'status' => $payment->status->value, 'status_label' => $payment->status->label(),
                'invoice' => $payment->invoice?->only(['id', 'number']),
            ]),
        ]);
    }

    public function store(Request $request, Therapist $therapist): RedirectResponse
    {
        $data = $this->choice($request);
        $payment = $this->subscriptions->subscribe($therapist, $data['plan'], $data['interval'], $request->string('coupon')->trim()->toString() ?: null);

        if ($payment === null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Your free trial has started.']);

            return to_route($therapist->onboarding_completed_at === null || $therapist->isVerified() ? 'therapist.dashboard' : 'therapist.verification');
        }

        return $this->toCheckout($payment);
    }

    public function change(Request $request, Therapist $therapist): RedirectResponse
    {
        $data = $this->choice($request);
        $result = $this->subscriptions->change($therapist->subscription ?? throw new BillingException('Choose a package first.'), $data['plan'], $data['interval']);

        if ($result['payment'] !== null) {
            return $this->toCheckout($result['payment']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $result['mode'] === 'applied' ? 'Your package has changed.' : 'Your package will change at the end of the period you have paid for.']);

        return back();
    }

    public function pay(Therapist $therapist): RedirectResponse
    {
        return $this->toCheckout($this->subscriptions->payNow($therapist->subscription ?? throw new BillingException('Choose a package first.')));
    }

    /** Shows the amount, then posts the signed form to PayFast. Card details never reach Therapista. */
    public function checkout(Therapist $therapist, string $reference): Response|RedirectResponse
    {
        $payment = $therapist->payments()->with('plan')->where('reference', $reference)->firstOrFail();

        if ($payment->status !== PaymentStatus::Pending) {
            return to_route('therapist.subscription');
        }

        return Inertia::render('therapist/Checkout', [
            'item' => $this->payments->itemName($payment),
            'list' => Money::format($payment->list_cents), 'discount' => $payment->discount_cents ? Money::format($payment->discount_cents) : null,
            'credit' => $payment->credit_cents ? Money::format($payment->credit_cents) : null, 'amount' => Money::format($payment->amount_cents),
            'interval' => $payment->billing_interval->value,
            'checkout' => $this->payments->checkout($payment),
        ]);
    }

    /** PayFast sends the browser here. Only its server-to-server message proves payment. */
    public function returned(Therapist $therapist): Response
    {
        $payment = $therapist->payments()->latest('updated_at')->first();

        return Inertia::render('therapist/PaymentReturn', [
            'status' => $payment?->status->value,
            'next' => $therapist->isVerified() || $therapist->verification_status->isAwaitingReview() ? route('therapist.dashboard') : route('therapist.verification'),
        ]);
    }

    public function cancelled(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'info', 'message' => 'The payment was not completed. You have not been charged.']);

        return to_route('therapist.subscription');
    }

    public function cancel(Request $request, Therapist $therapist): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
        $this->subscriptions->cancel($therapist->subscription ?? throw new BillingException('There is no subscription to cancel.'), $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your subscription will not renew.']);

        return back();
    }

    public function resume(Therapist $therapist): RedirectResponse
    {
        $this->subscriptions->resume($therapist->subscription ?? throw new BillingException('There is no subscription.'));

        return back();
    }

    public function keepPlan(Therapist $therapist): RedirectResponse
    {
        if ($therapist->subscription !== null) {
            $this->subscriptions->cancelScheduledChange($therapist->subscription);
        }

        return back();
    }

    public function invoice(Invoice $invoice, InvoiceService $invoices): HttpResponse
    {
        Gate::authorize('view', $invoice);

        return $invoices->download($invoice);
    }

    private function toCheckout(SubscriptionPayment $payment): RedirectResponse
    {
        // A coupon or credit can bring the price to nothing, and then there is nothing to pay.
        if ($payment->amount_cents === 0) {
            $this->payments->settle($payment, null);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Your package is active.']);

            return to_route('therapist.subscription');
        }

        return to_route('therapist.subscription.checkout', $payment->reference);
    }

    /** @return array{plan: SubscriptionPlan, interval: BillingInterval} */
    private function choice(Request $request): array
    {
        $data = $request->validate([
            'plan' => ['required', Rule::exists('subscription_plans', 'key')->where('is_active', true)->where('is_public', true)],
            'interval' => ['required', Rule::enum(BillingInterval::class)],
            'coupon' => ['nullable', 'string', 'max:40'],
        ]);

        return ['plan' => SubscriptionPlan::where('key', $data['plan'])->firstOrFail(), 'interval' => BillingInterval::from($data['interval'])];
    }
}
