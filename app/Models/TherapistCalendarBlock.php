<?php

namespace App\Models;

use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistCalendarBlock extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'reason' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<CalendarIntegration, $this> */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(CalendarIntegration::class, 'calendar_integration_id');
    }
}
