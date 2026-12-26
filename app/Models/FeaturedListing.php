<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeaturedListing extends Model
{
    /** Where a therapist can be featured. */
    public const PLACEMENTS = ['homepage' => 'Homepage', 'search' => 'Search results', 'category' => 'A specialisation page', 'location' => 'A city page', 'medical_aid' => 'A medical aid page'];

    /** Placements that belong to one page, and what that page is about. */
    public const TARGETS = ['category' => Category::class, 'location' => City::class, 'medical_aid' => MedicalScheme::class];

    protected $guarded = ['id'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @param Builder<FeaturedListing> $query */
    public function scopeLive(Builder $query, string $placement, ?int $targetId = null): void
    {
        $query->where('placement', $placement)->where('target_id', $targetId)->where('is_active', true)
            ->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }
}
