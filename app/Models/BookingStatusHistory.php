<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingStatusHistory extends Model
{
    use HasPersonalData;

    protected $table = 'booking_status_history';

    protected $guarded = ['id'];

    protected $casts = [
        'from_status' => BookingStatus::class,
        'to_status' => BookingStatus::class,
        'note' => 'encrypted',
    ];

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
