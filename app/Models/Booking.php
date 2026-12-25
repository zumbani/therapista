<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use App\Models\Concerns\HasPersonalData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Booking extends Model
{
    use HasPersonalData;

    protected $guarded = ['id'];

    protected $casts = [
        'mode' => ConsultationMode::class,
        'online_channel' => OnlineChannel::class,
        'status' => BookingStatus::class,
        'message' => 'encrypted',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'blocked_from' => 'datetime',
        'blocked_until' => 'datetime',
        'terms_accepted_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'first_name' => 'encrypted',
        'last_name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
        'cancellation_reason' => 'encrypted',
    ];

    /** @return BelongsTo<Therapist, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(Therapist::class);
    }

    /** @return BelongsTo<TherapistService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(TherapistService::class, 'therapist_service_id')->withTrashed();
    }

    /** @return BelongsTo<PracticeLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(PracticeLocation::class, 'practice_location_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BookingStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    /** @return HasMany<BookingRescheduleRequest, $this> */
    public function rescheduleRequests(): HasMany
    {
        return $this->hasMany(BookingRescheduleRequest::class);
    }

    /** @return HasOne<TherapistReview, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(TherapistReview::class);
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function clientName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function localStart(): CarbonImmutable
    {
        return $this->starts_at->setTimezone($this->timezone);
    }

    public function localEnd(): CarbonImmutable
    {
        return $this->ends_at->setTimezone($this->timezone);
    }

    public function clientMayCancel(): bool
    {
        return $this->status->isOccupying()
            && now()->addHours($this->cancel_notice_hours)->lessThanOrEqualTo($this->starts_at);
    }

    public function clientMayReschedule(): bool
    {
        return ($this->status === BookingStatus::Pending || $this->status->isAgreed())
            && now()->addHours($this->reschedule_notice_hours)->lessThanOrEqualTo($this->starts_at);
    }

    /** Signed link that lets a guest manage this booking without an account. */
    public function manageUrl(): string
    {
        return URL::temporarySignedRoute('bookings.manage', $this->ends_at->addDays(60), ['booking' => $this->reference]);
    }
}
