<?php

namespace App\Models;

use App\Enums\BillingInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SubscriptionPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<SubscriptionFeature, $this> */
    public function features(): BelongsToMany
    {
        return $this->belongsToMany(SubscriptionFeature::class, 'subscription_plan_features')->withPivot('is_enabled', 'limit_value')->withTimestamps();
    }

    public function priceFor(BillingInterval $interval): int
    {
        return $interval === BillingInterval::Month ? $this->monthly_cents : $this->annual_cents;
    }
}
