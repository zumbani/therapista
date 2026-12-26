<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistBookingSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'closed_on_public_holidays' => 'boolean',
        'waiting_list_enabled' => 'boolean',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    public function confirmsInstantly(): bool
    {
        return $this->confirmation_mode === 'instant';
    }

    /** From the start of one slot to the start of the next. */
    public function slotStepMinutes(): int
    {
        return max(5, $this->slot_interval_minutes + $this->buffer_minutes);
    }
}
