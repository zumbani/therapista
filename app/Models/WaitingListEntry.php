<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaitingListEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'preferred_mode' => ConsultationMode::class,
        'consented_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
