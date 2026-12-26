<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\ProfileValidationRules;
use App\Enums\AccountType;
use App\Enums\BookingStatus;
use App\Enums\ClientStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TherapistStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\SubscriptionService;
use App\Services\Impersonation;
use App\Services\NotificationCentre;
use App\Services\PrivacyService;
use App\Services\TherapistListingService;
use App\Services\VerificationService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TherapistController extends Controller
{
    use ProfileValidationRules;

    public function __construct(private readonly TherapistListingService $listings, private readonly AuditLogger $audit, private readonly Impersonation $impersonation) {}

    public function index(Request $request): Response
    {
        Gate::authorize(Permission::ViewTherapists->value);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'verification' => ['nullable', Rule::enum(VerificationStatus::class)],
            'listing' => ['nullable', 'in:listed,unlisted,suspended'], 'plan' => ['nullable', 'string', 'max:40'],
        ]);

        return Inertia::render('admin/Therapists', [
            'filters' => (object) array_filter($filters),
            'can' => ['edit' => $request->user()->can(Permission::ManageTherapists->value), 'impersonate' => $request->user()->can(Permission::ImpersonateTherapists->value)],
            'verificationOptions' => VerificationStatus::options(),
            'plans' => SubscriptionPlan::orderBy('rank')->get(['key', 'name'])->map(fn (SubscriptionPlan $plan) => ['value' => $plan->key, 'label' => $plan->name]),
            'therapists' => Therapist::with(['user', 'disciplines', 'subscription.plan'])
                ->when($filters['q'] ?? null, fn (Builder $query, string $term) => $query->where(fn (Builder $q) => $q->whereLike('display_name', "%{$term}%")
                    ->orWhereIn('user_id', User::where('account_type', AccountType::Therapist)->idsContaining(['email', 'name'], $term))
                    ->orWhereHas('registrations', fn (Builder $r) => $r->whereLike('registration_number', "%{$term}%"))))
                ->when($filters['verification'] ?? null, fn (Builder $query, string $status) => $query->where('verification_status', $status))
                ->when($filters['plan'] ?? null, fn (Builder $query, string $key) => $query->whereHas('subscription.plan', fn (Builder $q) => $q->where('key', $key)))
                ->when($filters['listing'] ?? null, fn (Builder $query, string $state) => match ($state) {
                    'listed' => $query->where('is_listed', true), 'unlisted' => $query->where('is_listed', false), default => $query->where('status', TherapistStatus::Suspended),
                })
                ->latest()->paginate(25)->withQueryString()->through(fn (Therapist $row) => [
                    'id' => $row->id, 'name' => $row->display_name, 'email' => $row->user->email, 'discipline' => $row->primaryDiscipline()?->name,
                    'verification' => $row->verification_status->value, 'verification_label' => $row->verification_status->label(),
                    'plan' => $row->subscription?->plan->name, 'subscription_label' => $row->subscription?->status->label(),
                    'listed' => $row->is_listed, 'suspended' => $row->status === TherapistStatus::Suspended, 'joined' => $row->created_at?->format('j M Y'),
                ]),
        ]);
    }

    public function show(Request $request, int $therapist): Response
    {
        Gate::authorize(Permission::ViewTherapists->value);
        $row = Therapist::with(['user', 'disciplines', 'registrations.authority', 'locations.city', 'locations.suburb', 'subscription.plan', 'entitlementOverrides.feature'])->findOrFail($therapist);
        $canBilling = $request->user()->can(Permission::ViewSubscriptions->value);
        $time = fn ($value) => $value?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i');

        return Inertia::render('admin/Therapist', [
            'therapist' => [
                'id' => $row->id, 'suspended' => $row->status === TherapistStatus::Suspended, 'listed' => $row->is_listed, 'url' => $row->is_listed ? $row->profileUrl() : null,
                'verification' => $row->verification_status->value, 'verification_label' => $row->verification_status->label(), 'verification_expires' => $row->verification_expires_on?->format('j M Y'),
                'disciplines' => $row->disciplines->pluck('name'), 'joined' => $time($row->created_at), 'last_login' => $time($row->user->last_login_at),
                'registrations' => $row->registrations->map(fn ($r) => ['authority' => $r->authority->abbreviation, 'number' => $r->registration_number, 'expires' => $r->expires_on?->format('j M Y')]),
                'locations' => $row->locations->map(fn ($l) => $l->name.', '.$l->areaLabel()),
                'account' => [...$row->user->only(['first_name', 'last_name']), 'name' => $row->user->name, 'email' => $row->user->email, 'phone' => $row->user->phone, 'email_verified' => $row->user->email_verified_at !== null, 'two_factor' => $row->user->hasEnabledTwoFactorAuthentication()],
                'sign_in_obstacle' => $this->impersonation->obstacle($row),
                'blockers' => $row->is_listed ? [] : $this->listings->blockers($row),
            ],
            'profile' => [...$row->only(['display_name', 'professional_title', 'short_intro', 'biography', 'website', 'telephone', 'whatsapp']), 'client_status' => $row->client_status->value],
            'clientStatuses' => ClientStatus::options(),
            'latestVerification' => $row->verifications()->latest('id')->value('id'),
            'can' => [
                'impersonate' => $request->user()->can(Permission::ImpersonateTherapists->value),
                'edit' => $request->user()->can(Permission::ManageTherapists->value), 'accounts' => $request->user()->can(Permission::ManageAccounts->value),
                'verify' => $request->user()->can(Permission::ReviewVerifications->value), 'billing' => $request->user()->can(Permission::ManageSubscriptions->value),
            ],
            'subscription' => $canBilling && $row->subscription !== null ? [
                'plan' => $row->subscription->plan->key, 'plan_name' => $row->subscription->plan->name, 'status' => $row->subscription->status->value, 'status_label' => $row->subscription->status->label(),
                'period_end' => $time($row->subscription->current_period_end), 'interval' => $row->subscription->billing_interval->label(),
            ] : null,
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('rank')->get()->map(fn (SubscriptionPlan $plan) => ['value' => $plan->key, 'label' => $plan->name]),
            'payments' => $canBilling ? $row->payments()->with(['plan', 'invoice'])->latest()->limit(20)->get()->map(fn (SubscriptionPayment $p) => [
                'id' => $p->id, 'date' => $time($p->created_at), 'plan' => $p->plan->name, 'amount' => Money::format($p->amount_cents), 'status' => $p->status->value, 'status_label' => $p->status->label(), 'invoice' => $p->invoice?->only(['id', 'number']),
            ]) : [],
            'history' => $canBilling && $row->subscription !== null ? $row->subscription->history()->latest('id')->limit(30)->get()->map(fn (SubscriptionHistory $h) => ['event' => str_replace('_', ' ', $h->event), 'note' => $h->note, 'at' => $time($h->created_at)]) : [],
            'overrides' => $row->entitlementOverrides->map(fn ($o) => ['id' => $o->id, 'feature' => $o->feature->name, 'enabled' => $o->is_enabled, 'limit' => $o->limit_value, 'expires' => $o->expires_at?->format('j M Y'), 'reason' => $o->reason]),
            'features' => SubscriptionFeature::orderBy('sort_order')->get(['id', 'name', 'type']),
            'audit' => AuditLog::with(['user', 'impersonator'])->where(fn ($q) => $q->where('subject_type', $row->getMorphClass())->where('subject_id', $row->id))->orWhere('user_id', $row->user_id)->latest('id')->limit(30)->get()
                ->map(fn (AuditLog $log) => ['action' => $log->action, 'who' => $log->who(), 'summary' => $log->summary, 'at' => $time($log->created_at)]),
        ]);
    }

    /** For someone who asks to be signed up. They choose their own password from the email. */
    public function store(Request $request, NotificationCentre $notifications): RedirectResponse
    {
        Gate::authorize(Permission::ManageTherapists->value);
        $data = $request->validate([...$this->profileRules(), 'phone' => ['required', ...array_slice($this->profileRules()['phone'], 1)]]);

        $therapist = DB::transaction(function () use ($data) {
            $user = new User([...$data, 'email' => Str::lower($data['email']), 'password' => Str::random(60)]);
            $user->account_type = AccountType::Therapist;
            $user->save();
            $user->assignRole(Role::Therapist->value);

            return $user->therapist()->create(['display_name' => $user->name]);
        });
        $this->audit->record('therapist.created', $therapist);
        $notifications->therapistInvited($therapist, Password::createToken($therapist->user));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Therapist added. They receive an email to set their password.']);

        return to_route('admin.therapists.show', $therapist->id);
    }

    /** The name, address and number they log in with, which are not public. */
    public function updateAccount(Request $request, Therapist $record, NotificationCentre $notifications): RedirectResponse
    {
        Gate::authorize(Permission::ManageTherapists->value);
        $user = $record->user;
        $data = $request->validate($this->profileRules($user->id));
        $oldAddress = $user->email;
        $before = $user->only(['first_name', 'last_name', 'email', 'phone']);
        $user->fill([...$data, 'email' => Str::lower($data['email'])]);
        // Compared as text: while APP_PREVIOUS_KEYS is set, encrypted columns always count as changed.
        $changes = array_keys(array_diff_assoc($user->only(array_keys($before)), $before));

        if (in_array('email', $changes, true)) {
            $user->email_verified_at = null;
        }

        $user->save();

        if (in_array('email', $changes, true)) {
            $user->sendEmailVerificationNotification();
            // The old address hears about it, in case the request did not come from them.
            $notifications->signInAddressChanged($oldAddress, $user->first_name);
        }

        return $this->done($record, 'therapist.account_updated', changes: $changes);
    }

    public function destroy(Request $request, Therapist $record, PrivacyService $privacy): RedirectResponse
    {
        Gate::authorize(Permission::ManageTherapists->value);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:400']])['reason'];

        if ($record->bookings()->whereIn('status', BookingStatus::occupying())->where('ends_at', '>', now())->exists()) {
            throw ValidationException::withMessages(['delete' => 'There are upcoming appointments with this therapist. Cancel them first, so that the clients are told.']);
        }

        abort_if($record->user->isStaff(), 403);
        $this->audit->record('therapist.deleted', $record, $reason);
        $privacy->erase($record->user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The account is deleted.']);

        return to_route('admin.therapists.index');
    }

    public function update(Request $request, Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ManageTherapists->value);
        $record->update($request->validate([
            'display_name' => ['required', 'string', 'max:150'], 'professional_title' => ['nullable', 'string', 'max:150'],
            'short_intro' => ['nullable', 'string', 'max:300'], 'biography' => ['nullable', 'string', 'max:6000'],
            'website' => ['nullable', 'url:http,https', 'max:255'], 'telephone' => ['nullable', 'string', 'max:30'], 'whatsapp' => ['nullable', 'string', 'max:30'],
            'client_status' => ['required', Rule::enum(ClientStatus::class)],
        ]));

        return $this->done($record, 'therapist.updated', changes: array_keys($record->getChanges()));
    }

    public function suspend(Request $request, Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ManageAccounts->value);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $record->update(['status' => TherapistStatus::Suspended]);
        $record->user->forceFill(['status' => 'suspended'])->save();
        DB::table('sessions')->where('user_id', $record->user_id)->delete();

        return $this->done($record, 'therapist.suspended', $reason);
    }

    public function activate(Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ManageAccounts->value);
        $record->update(['status' => $record->onboarding_completed_at === null ? TherapistStatus::Draft : TherapistStatus::Submitted]);
        $record->user->forceFill(['status' => 'active'])->save();

        return $this->done($record, 'therapist.activated');
    }

    public function resetAccess(Request $request, Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ManageAccounts->value);
        Password::sendResetLink(['email' => $record->user->email]);

        if ($request->boolean('clear_two_factor')) {
            $record->user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        }

        return $this->done($record, 'therapist.access_reset', $request->boolean('clear_two_factor') ? 'Reset link sent, two-factor removed' : 'Reset link sent');
    }

    public function revokeVerification(Request $request, Therapist $record, VerificationService $verification): RedirectResponse
    {
        Gate::authorize(Permission::ReviewVerifications->value);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'status' => ['required', 'in:suspended,expired,information_required']]);
        $verification->revoke($record, VerificationStatus::from($data['status']), $data['reason']);

        return $this->done($record);
    }

    public function subscription(Request $request, Therapist $record, SubscriptionService $subscriptions): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $data = $request->validate([
            'action' => ['required', 'in:grant,suspend,reactivate'], 'reason' => ['required', 'string', 'max:400'],
            'plan' => ['required_if:action,grant', 'nullable', 'exists:subscription_plans,key'], 'days' => ['required_if:action,grant', 'nullable', 'integer', 'between:1,730'],
        ]);

        if ($data['action'] === 'grant') {
            $subscriptions->grant($record, SubscriptionPlan::where('key', $data['plan'])->firstOrFail(), (int) $data['days'], $data['reason']);
        } else {
            abort_if($record->subscription === null, 404);
            $subscriptions->{$data['action']}($record->subscription, $data['reason']);
        }

        return $this->done($record, "subscription.{$data['action']}", $data['reason']);
    }

    public function addOverride(Request $request, Therapist $record): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $data = $request->validate([
            'subscription_feature_id' => ['required', 'exists:subscription_features,id'], 'is_enabled' => ['required', 'boolean'],
            'limit_value' => ['nullable', 'integer', 'between:0,1000'], 'expires_at' => ['nullable', 'date', 'after:today'], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $record->entitlementOverrides()->updateOrCreate(['subscription_feature_id' => $data['subscription_feature_id']], [...$data, 'granted_by' => $request->user()->id]);

        return $this->done($record, 'entitlement.override_added', $data['reason']);
    }

    public function removeOverride(Therapist $record, int $override): RedirectResponse
    {
        Gate::authorize(Permission::ManageSubscriptions->value);
        $record->entitlementOverrides()->findOrFail($override)->delete();

        return $this->done($record, 'entitlement.override_removed');
    }

    /** @param list<string>|null $changes */
    private function done(Therapist $therapist, ?string $action = null, ?string $summary = null, ?array $changes = null): RedirectResponse
    {
        if ($action !== null) {
            $this->audit->record($action, $therapist, $summary, $changes);
        }

        $this->listings->refresh($therapist->refresh());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved.']);

        return back();
    }
}
