<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarSyncEvent extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<CalendarIntegration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(CalendarIntegration::class, 'calendar_integration_id');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
