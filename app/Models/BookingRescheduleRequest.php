<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingRescheduleRequest extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'previous_starts_at' => 'datetime',
        'proposed_starts_at' => 'datetime',
        'responded_at' => 'datetime',
        'previous_status' => BookingStatus::class,
        'reason' => 'encrypted',
    ];

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
