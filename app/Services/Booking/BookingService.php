<?php

namespace App\Services\Booking;

use App\Enums\BookingStatus;
use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\OnlineChannel;
use App\Exceptions\BookingException;
use App\Jobs\SyncBookingToCalendar;
use App\Models\Booking;
use App\Models\BookingRescheduleRequest;
use App\Models\ServiceMode;
use App\Models\Therapist;
use App\Models\TherapistBookingSetting;
use App\Models\TherapistService;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\AuditLogger;
use App\Services\NotificationCentre;
use App\Services\TherapistListingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every change to a booking. Anything that takes a time slot first locks the
 * therapist's row, so requests for one therapist are decided one at a time and
 * two clients can never hold overlapping appointments.
 */
class BookingService
{
    public const CLIENT = 'client';

    public const THERAPIST = 'therapist';

    public const SYSTEM = 'system';

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly TherapistListingService $listings,
        private readonly NotificationCentre $notifications,
        private readonly AnalyticsService $analytics,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{first_name: string, last_name: string, email: string, phone: string, message?: string|null}  $client
     */
    public function create(
        Therapist $therapist,
        TherapistService $service,
        ConsultationMode $mode,
        ?int $locationId,
        ?OnlineChannel $channel,
        CarbonImmutable $start,
        array $client,
        ?User $user = null,
    ): Booking {
        $booking = DB::transaction(function () use ($therapist, $service, $mode, $locationId, $channel, $start, $client, $user) {
            $therapist = $this->lock($therapist);
            $settings = $this->ensureTakesBookings($therapist);
            $offer = $this->resolveOffer($therapist, $service, $mode, $locationId, $channel);

            if (! $this->availability->isAvailable($therapist, $service, $offer, $locationId, $start)) {
                throw new BookingException('That time has just been taken or is no longer available. Please choose another.');
            }

            $end = $start->addMinutes($offer->duration_minutes);
            $status = $settings->confirmsInstantly() ? BookingStatus::Confirmed : BookingStatus::Pending;

            $booking = Booking::create([
                'reference' => $this->reference(),
                'therapist_id' => $therapist->id,
                'therapist_service_id' => $service->id,
                'practice_location_id' => $mode === ConsultationMode::InPerson ? $locationId : null,
                'user_id' => $user?->id,
                'mode' => $mode,
                'online_channel' => $mode === ConsultationMode::Online ? $channel : null,
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'blocked_from' => $start->utc(),
                'blocked_until' => $this->availability->blockedUntil($end, $service, $settings)->utc(),
                'timezone' => config('therapista.timezone'),
                'status' => $status,
                'service_name' => $service->name,
                'duration_minutes' => $offer->duration_minutes,
                'fee_cents' => $offer->fee_cents,
                'first_name' => $client['first_name'],
                'last_name' => $client['last_name'],
                'email' => Str::lower($client['email']),
                'phone' => $client['phone'],
                'message' => $client['message'] ?? null,
                'cancel_notice_hours' => $settings->cancel_notice_hours,
                'reschedule_notice_hours' => $settings->reschedule_notice_hours,
                'terms_accepted_at' => now(),
                'confirmed_at' => $status === BookingStatus::Confirmed ? now() : null,
            ]);

            $this->history($booking, null, $status, self::CLIENT, $user?->id);

            return $booking;
        }, attempts: 3);

        $this->afterChange($booking);
        $this->analytics->increment($booking->therapist, 'bookings');
        $this->notifications->bookingCreated($booking);
        $this->audit->record('booking.created', $booking, $booking->reference);

        return $booking;
    }

    public function confirm(Booking $booking, User $actor): void
    {
        $this->transition($booking, [BookingStatus::Pending], BookingStatus::Confirmed, self::THERAPIST, $actor->id, changes: ['confirmed_at' => now()]);
        $this->afterChange($booking);
        $this->notifications->bookingConfirmed($booking);
    }

    public function decline(Booking $booking, ?User $actor, ?string $reason = null): void
    {
        $this->transition($booking, [BookingStatus::Pending], BookingStatus::Declined, $actor ? self::THERAPIST : self::SYSTEM, $actor?->id, $reason);
        $this->afterChange($booking);
        $this->notifications->bookingDeclined($booking, $reason);
    }

    public function cancelByClient(Booking $booking, ?User $actor, ?string $reason = null): void
    {
        if (! $booking->clientMayCancel()) {
            throw new BookingException("Online cancellation closes {$booking->cancel_notice_hours} hours before the appointment. Please contact the practitioner directly.");
        }

        $this->cancel($booking, BookingStatus::CancelledByClient, self::CLIENT, $actor?->id, $reason);
        $this->notifications->bookingCancelled($booking, byClient: true);
    }

    public function cancelByTherapist(Booking $booking, User $actor, ?string $reason = null): void
    {
        $this->cancel($booking, BookingStatus::CancelledByTherapist, self::THERAPIST, $actor->id, $reason);
        $this->notifications->bookingCancelled($booking, byClient: false);
    }

    /** A client asks for a new time. With instant confirmation it moves at once. */
    public function requestReschedule(Booking $booking, CarbonImmutable $start, ?User $actor, ?string $reason = null): Booking
    {
        if (! $booking->clientMayReschedule()) {
            throw new BookingException("Online rescheduling closes {$booking->reschedule_notice_hours} hours before the appointment. Please contact the practitioner directly.");
        }

        $request = DB::transaction(function () use ($booking, $start, $actor, $reason) {
            $therapist = $this->lock($booking->therapist);
            $settings = $this->ensureTakesBookings($therapist);
            $booking->refresh();
            $this->ensureSlotFor($booking, $therapist, $start);

            $request = $booking->rescheduleRequests()->create([
                'requested_by' => self::CLIENT,
                'previous_starts_at' => $booking->starts_at,
                'proposed_starts_at' => $start->utc(),
                'previous_status' => $booking->status,
                'reason' => $reason,
            ]);

            if ($settings->confirmsInstantly()) {
                $this->move($booking, $start, self::CLIENT, $actor?->id);
                $request->update(['status' => 'approved', 'responded_at' => now()]);
            } else {
                $from = $booking->status;
                $booking->update(['status' => BookingStatus::RescheduleRequested]);
                $this->history($booking, $from, BookingStatus::RescheduleRequested, self::CLIENT, $actor?->id, $reason);
            }

            return $request;
        }, attempts: 3);

        $this->afterChange($booking);
        $request->status === 'approved'
            ? $this->notifications->bookingRescheduled($booking, byClient: true)
            : $this->notifications->rescheduleRequested($request->setRelation('booking', $booking));

        return $booking;
    }

    public function approveReschedule(Booking $booking, User $actor): void
    {
        DB::transaction(function () use ($booking, $actor) {
            $therapist = $this->lock($booking->therapist);
            $booking->refresh();
            $request = $this->pendingRequest($booking);
            $this->ensureSlotFor($booking, $therapist, $request->proposed_starts_at);
            $this->move($booking, $request->proposed_starts_at, self::THERAPIST, $actor->id);
            $request->update(['status' => 'approved', 'responded_at' => now()]);
        }, attempts: 3);

        $this->afterChange($booking);
        $this->notifications->bookingRescheduled($booking, byClient: true);
    }

    public function declineReschedule(Booking $booking, ?User $actor): void
    {
        DB::transaction(function () use ($booking, $actor) {
            $this->lock($booking->therapist);
            $booking->refresh();
            $request = $this->pendingRequest($booking);
            $booking->update(['status' => $request->previous_status]);
            $this->history($booking, BookingStatus::RescheduleRequested, $request->previous_status, $actor ? self::THERAPIST : self::SYSTEM, $actor?->id, 'Reschedule declined');
            $request->update(['status' => 'declined', 'responded_at' => now()]);
        });

        $this->afterChange($booking);
        $this->notifications->rescheduleDeclined($booking);
    }

    /** The therapist moves an appointment themselves. */
    public function rescheduleByTherapist(Booking $booking, CarbonImmutable $start, User $actor): void
    {
        DB::transaction(function () use ($booking, $start, $actor) {
            $therapist = $this->lock($booking->therapist);
            $booking->refresh();

            if (! $booking->status->isOccupying()) {
                throw new BookingException('Only an upcoming appointment can be moved.');
            }

            $this->ensureSlotFor($booking, $therapist, $start);
            $booking->rescheduleRequests()->where('status', 'pending')->update(['status' => 'superseded', 'responded_at' => now()]);
            $this->move($booking, $start, self::THERAPIST, $actor->id);
        }, attempts: 3);

        $this->afterChange($booking);
        $this->notifications->bookingRescheduled($booking, byClient: false);
    }

    public function complete(Booking $booking, ?User $actor): void
    {
        $this->ensureStarted($booking);
        $this->transition($booking, [BookingStatus::Confirmed, BookingStatus::Rescheduled, BookingStatus::NoShow], BookingStatus::Completed, $actor ? self::THERAPIST : self::SYSTEM, $actor?->id);
        $this->notifications->reviewInvitation($booking);
    }

    public function markNoShow(Booking $booking, User $actor): void
    {
        $this->ensureStarted($booking);
        $this->transition($booking, [BookingStatus::Confirmed, BookingStatus::Rescheduled, BookingStatus::Completed], BookingStatus::NoShow, self::THERAPIST, $actor->id);
    }

    // Internals -------------------------------------------------------------------

    private function lock(Therapist $therapist): Therapist
    {
        return Therapist::whereKey($therapist->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureTakesBookings(Therapist $therapist): TherapistBookingSetting
    {
        $settings = $therapist->bookingSettings;

        if ($settings === null || ! $therapist->is_listed || ! $this->listings->canTakeBookings($therapist)) {
            throw new BookingException('This practitioner does not take online bookings at the moment. You can send an enquiry instead.');
        }

        return $settings;
    }

    private function resolveOffer(Therapist $therapist, TherapistService $service, ConsultationMode $mode, ?int $locationId, ?OnlineChannel $channel): ServiceMode
    {
        if ($service->therapist_id !== $therapist->id || ! $service->is_active || ! $service->is_bookable) {
            throw new BookingException('This service cannot be booked online.');
        }

        if ($therapist->client_status === ClientStatus::NotAccepting || ! $service->accepts_new_clients) {
            throw new BookingException('This practitioner is not accepting new clients for this service.');
        }

        $offer = $service->mode($mode) ?? throw new BookingException("This service is not offered {$this->phrase($mode)}.");

        if ($mode === ConsultationMode::InPerson && ! $service->locations()->where('practice_locations.id', $locationId)->where('is_active', true)->exists()) {
            throw new BookingException('Please choose one of the practice locations offered for this service.');
        }

        if ($mode === ConsultationMode::Online && ! in_array($channel, $offer->channels(), true)) {
            throw new BookingException('Please choose how you would like to meet online.');
        }

        return $offer;
    }

    private function ensureSlotFor(Booking $booking, Therapist $therapist, CarbonImmutable $start): void
    {
        $offer = $booking->service->mode($booking->mode);

        if ($offer === null || ! $this->availability->isAvailable($therapist, $booking->service, $offer, $booking->practice_location_id, $start, $booking->id)) {
            throw new BookingException('That time is not available. Please choose another.');
        }
    }

    private function move(Booking $booking, CarbonImmutable $start, string $actor, ?int $actorId): void
    {
        $settings = $booking->therapist->bookingSettings ?? throw new BookingException('Booking settings are missing.');
        $from = $booking->status;
        $end = $start->addMinutes($booking->duration_minutes);

        $booking->update([
            'starts_at' => $start->utc(),
            'ends_at' => $end->utc(),
            'blocked_from' => $start->utc(),
            'blocked_until' => $this->availability->blockedUntil($end, $booking->service, $settings)->utc(),
            'status' => BookingStatus::Rescheduled,
            'confirmed_at' => $booking->confirmed_at ?? now(),
        ]);
        $this->history($booking, $from, BookingStatus::Rescheduled, $actor, $actorId, 'Moved to '.$booking->localStart()->format('j M Y H:i'));
    }

    private function cancel(Booking $booking, BookingStatus $status, string $actor, ?int $actorId, ?string $reason): void
    {
        $this->transition($booking, BookingStatus::occupying(), $status, $actor, $actorId, $reason, [
            'cancelled_at' => now(), 'cancellation_reason' => $reason,
        ]);
        $booking->rescheduleRequests()->where('status', 'pending')->update(['status' => 'superseded', 'responded_at' => now()]);
        $this->afterChange($booking);
    }

    /**
     * @param  list<BookingStatus>  $allowedFrom
     * @param  array<string, mixed>  $changes
     */
    private function transition(Booking $booking, array $allowedFrom, BookingStatus $to, string $actor, ?int $actorId, ?string $note = null, array $changes = []): void
    {
        DB::transaction(function () use ($booking, $allowedFrom, $to, $actor, $actorId, $note, $changes) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $allowedFrom, true)) {
                throw new BookingException("This appointment is {$locked->status->label()} and cannot be changed that way.");
            }

            $from = $locked->status;
            $locked->update(['status' => $to, ...$changes]);
            $this->history($locked, $from, $to, $actor, $actorId, $note);
        });

        $booking->refresh();
    }

    private function history(Booking $booking, ?BookingStatus $from, BookingStatus $to, string $actor, ?int $actorId, ?string $note = null): void
    {
        $booking->history()->create([
            'from_status' => $from, 'to_status' => $to, 'actor' => $actor, 'actor_id' => $actorId, 'note' => $note,
        ]);
    }

    private function pendingRequest(Booking $booking): BookingRescheduleRequest
    {
        return $booking->status === BookingStatus::RescheduleRequested
            ? $booking->rescheduleRequests()->where('status', 'pending')->latest('id')->firstOrFail()
            : throw new BookingException('There is no reschedule request to answer.');
    }

    private function ensureStarted(Booking $booking): void
    {
        if ($booking->starts_at->isFuture()) {
            throw new BookingException('You can only do this once the appointment has started.');
        }
    }

    private function afterChange(Booking $booking): void
    {
        $this->listings->refresh($booking->therapist);
        SyncBookingToCalendar::dispatch($booking->id)->afterCommit();
    }

    private function reference(): string
    {
        // No vowels or lookalikes, so a reference is easy to read out by phone.
        do {
            $reference = 'TB-'.collect(range(1, 8))->map(fn () => 'BCDFGHJKLMNPQRSTVWXZ23456789'[random_int(0, 27)])->implode('');
        } while (Booking::where('reference', $reference)->exists());

        return $reference;
    }

    private function phrase(ConsultationMode $mode): string
    {
        return $mode === ConsultationMode::Online ? 'online' : 'face-to-face';
    }
}
