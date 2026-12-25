<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeaturedListing extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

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
