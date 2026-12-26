<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use App\Models\Concerns\HasPersonalData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaitingListEntry extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'preferred_mode' => ConsultationMode::class,
        'consented_at' => 'datetime',
        'notified_at' => 'datetime',
        'name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
