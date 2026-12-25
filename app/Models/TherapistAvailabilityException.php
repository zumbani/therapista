<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistAvailabilityException extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_closed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }
}
