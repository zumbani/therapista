<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceAvailabilityRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mode' => ConsultationMode::class,
        ];
    }

    /** @return BelongsTo<TherapistService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(TherapistService::class, 'therapist_service_id');
    }
}
