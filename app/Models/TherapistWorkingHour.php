<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TherapistWorkingHour extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mode' => ConsultationMode::class,
        ];
    }

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<PracticeLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(PracticeLocation::class, 'practice_location_id');
    }
}
