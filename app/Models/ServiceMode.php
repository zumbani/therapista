<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One way a service is offered, with its own fee and length. A service with no
 * row for a mode is not offered in that mode, in search or in booking.
 */
class ServiceMode extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mode' => ConsultationMode::class,
            'offers_video' => 'boolean',
            'offers_telephone' => 'boolean',
            'offers_other_online' => 'boolean',
        ];
    }

    /** @return BelongsTo<TherapistService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(TherapistService::class, 'therapist_service_id');
    }

    /** @return list<OnlineChannel> */
    public function channels(): array
    {
        return array_values(array_filter([
            $this->offers_video ? OnlineChannel::Video : null,
            $this->offers_telephone ? OnlineChannel::Telephone : null,
            $this->offers_other_online ? OnlineChannel::Other : null,
        ]));
    }
}
