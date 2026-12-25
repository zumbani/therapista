<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingRescheduleRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'previous_starts_at' => 'datetime',
            'proposed_starts_at' => 'datetime',
            'responded_at' => 'datetime',
            'previous_status' => BookingStatus::class,
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
