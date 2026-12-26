<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntitlementOverride extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'is_enabled' => 'boolean',
        'expires_at' => 'datetime',
        'reason' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<SubscriptionFeature, $this> */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(SubscriptionFeature::class, 'subscription_feature_id');
    }
}
