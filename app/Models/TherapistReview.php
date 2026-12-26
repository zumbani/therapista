<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TherapistReview extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'status' => ReviewStatus::class,
        'response_status' => ReviewStatus::class,
        'moderated_at' => 'datetime',
        'display_name' => 'encrypted',
        'body' => 'encrypted',
        'response' => 'encrypted',
        'dispute_reason' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return HasMany<ReviewReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }
}
