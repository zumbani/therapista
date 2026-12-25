<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessPayFastNotification;
use App\Models\Subscription;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Models\WebhookEvent;
use App\Services\AuditLogger;
use App\Services\Billing\PaymentProcessor;
use App\Services\SubscriptionEntitlementService;
use App\Services\TherapistListingService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function subscriptions(Request $request): Response
    {
        Gate::authorize(Permission::ViewSubscriptions->value);
        $status = SubscriptionStatus::tryFrom($request->string('status')->toString());

        return Inertia::render('admin/Subscriptions', [
            'status' => $status?->value, 'statuses' => SubscriptionStatus::options(),
            'subscriptions' => Subscription::with(['therapist', 'plan'])->when($status, fn ($q) => $q->where('status', $status))->latest('updated_at')->paginate(25)->withQueryString()->through(fn (Subscription $row) => [
                'id' => $row->id, 'therapist_id' => $row->therapist_id, 'name' => $row->therapist->display_name, 'plan' => $row->plan->name, 'interval' => $row->billing_interval->label(),
                'status' => $row->status->value, 'status_label' => $row->status->label(), 'cancelling' => $row->cancel_at_period_end, 'period_end' => $row->current_period_end?->format('j M Y'), 'attempts' => $row->failed_attempts,
            ]),
        ]);
    }

    public function plans(): Response
    {
        Gate::authorize(Permission::ManageSubscriptions->value);

        return Inertia::render('admin/Plans', [
            'plans' => SubscriptionPlan::with('features')->orderBy('rank')->get()->map(fn (SubscriptionPlan $plan) => [
                ...$plan->only(['id', 'key', 'name', 'tagline', 'trial_days', 'rank', 'is_public', 'is_active']), 'monthly' => $plan->monthly_cents / 100, 'annual' => $plan->annual_cents / 100,
                'features' => $plan->features->mapWithKeys(fn (SubscriptionFeature $feature) => [$feature->id => ['is_enabled' => (bool) $feature->pivot->getAttribute('is_enabled'), 'limit_value' => $feature->pivot->getAttribute('limit_value')]]),
            ]),
            'features' => SubscriptionFeature::orderBy('sort_order')->get(['id', 'name', 'type']),
        ]);
    }

    public function savePlan(Request $request, SubscriptionEntitlementService $entitlements, TherapistListingService $listings, ?int $id = null): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'tagline' => ['nullable', 'string', 'max:255'],
            'monthly' => ['required', 'numeric', 'between:0,100000'], 'annual' => ['required', 'numeric', 'between:0,1000000'],
            'trial_days' => ['required', 'integer', 'between:0,365'], 'rank' => ['required', 'integer', 'between:0,100'], 'is_public' => ['boolean'], 'is_active' => ['boolean'],
            'features' => ['present', 'array'], 'features.*.is_enabled' => ['required', 'boolean'], 'features.*.limit_value' => ['nullable', 'integer', 'between:0,10000'],
        ]);
        $plan = $id === null ? new SubscriptionPlan(['key' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]) : SubscriptionPlan::findOrFail($id);
        $known = SubscriptionFeature::pluck('id')->flip();

        DB::transaction(function () use ($plan, $data, $known) {
            $plan->fill([
                ...collect($data)->only(['name', 'tagline', 'trial_days', 'rank', 'is_public', 'is_active'])->all(),
                'monthly_cents' => Money::fromRand($data['monthly']), 'annual_cents' => Money::fromRand($data['annual']),
            ])->save();
            $plan->features()->sync(collect((array) $data['features'])->intersectByKeys($known)->map(fn (array $row) => ['is_enabled' => $row['is_enabled'], 'limit_value' => $row['limit_value'] ?? null]));
        });
        $entitlements->flush();
        Therapist::whereHas('subscription', fn ($q) => $q->where('subscription_plan_id', $plan->id))->each(fn (Therapist $therapist) => $listings->refresh($therapist));
        $this->audit->record('plan.saved', $plan, $plan->name, $plan->getChanges());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Package saved. New prices apply from the next payment.']);

        return back();
    }

    public function payments(Request $request): Response
    {
        Gate::authorize(Permission::ViewSubscriptions->value);
        $status = PaymentStatus::tryFrom($request->string('status')->toString());

        return Inertia::render('admin/Payments', [
            'status' => $status?->value, 'statuses' => PaymentStatus::options(), 'canManage' => $request->user()->can(Permission::ManageSubscriptions->value),
            'payments' => SubscriptionPayment::with(['therapist', 'plan', 'invoice'])->when($status, fn ($q) => $q->where('status', $status))->latest()->paginate(25)->withQueryString()->through(fn (SubscriptionPayment $row) => [
                'id' => $row->id, 'reference' => $row->reference, 'gateway_id' => $row->gateway_payment_id, 'therapist_id' => $row->therapist_id, 'name' => $row->therapist->display_name, 'plan' => $row->plan->name,
                'amount' => Money::format($row->amount_cents), 'status' => $row->status->value, 'status_label' => $row->status->label(), 'reason' => $row->failure_reason,
                'date' => $row->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i'), 'invoice' => $row->invoice?->only(['id', 'number']),
            ]),
        ]);
    }

    /** Records what the gateway dashboard shows. It never moves money. */
    public function resolvePayment(Request $request, SubscriptionPayment $payment, PaymentProcessor $processor): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $data = $request->validate([
            'action' => ['required', 'in:settle,fail,refund'], 'reason' => ['required', 'string', 'max:250'],
            'gateway_payment_id' => ['nullable', 'required_if:action,settle', 'string', 'max:60', Rule::unique('subscription_payments')->ignore($payment)],
        ]);
        $open = [PaymentStatus::Pending, PaymentStatus::Processing, PaymentStatus::Failed];
        abort_unless($data['action'] === 'refund' ? $payment->status === PaymentStatus::Paid : in_array($payment->status, $open, true), 409, 'This payment cannot be changed that way.');

        match ($data['action']) {
            'settle' => $processor->settle($payment, $data['gateway_payment_id']),
            'fail' => $processor->fail($payment, $data['reason']),
            default => $processor->refund($payment, $data['reason']),
        };
        $this->audit->record("payment.{$data['action']}", $payment, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment updated.']);

        return back();
    }

    public function retryWebhook(WebhookEvent $event): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        ProcessPayFastNotification::dispatch($event->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Queued again.']);

        return back();
    }
}
