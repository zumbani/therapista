<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['gateway_token'];

    protected function casts(): array
    {
        return [
            'billing_interval' => BillingInterval::class,
            'pending_interval' => BillingInterval::class,
            'status' => SubscriptionStatus::class,
            'started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'cancelled_at' => 'datetime',
            'ended_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'gateway_token' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'pending_plan_id');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** @return HasMany<SubscriptionHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(SubscriptionHistory::class);
    }

    /** Whether the plan's features apply right now, including the grace period. */
    public function grantsAccess(): bool
    {
        return match ($this->status) {
            SubscriptionStatus::Active, SubscriptionStatus::Trialing => true,
            SubscriptionStatus::PastDue => $this->grace_ends_at !== null && $this->grace_ends_at->isFuture(),
            default => false,
        };
    }
}
